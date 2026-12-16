<?php

namespace App\Features\Locations\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PsgcLocationService
{
    private const CACHE_TTL_SECONDS = 86400; // 24 hours

    public function __construct(
        private readonly bool $skipExternalInTesting = true,
    ) {}

    /**
     * Built-in fallback Philippine administrative hierarchy for offline / test resilience.
     * Keys: province_name => [city_name => [barangay_name, ...]]
     *
     * @var array<string, array<string, list<string>>>
     */
    private const FALLBACK_HIERARCHY = [
        'Metro Manila' => [
            'Quezon City' => ['Bagumbayan', 'Commonwealth', 'Diliman', 'Kamuning', 'Katipunan', 'Loyola Heights', 'Project 4', 'South Triangle', 'Tandang Sora', 'UP Campus'],
            'Makati City' => ['Bel-Air', 'Forbes Park', 'Guadalupe Nuevo', 'Legazpi Village', 'Poblacion', 'Salcedo Village', 'San Lorenzo', 'Urdaneta'],
            'Taguig City' => ['Bagumbayan', 'Bambang', 'Fort Bonifacio', 'Lower Bicutan', 'Pinagsama', 'Upper Bicutan', 'Ususan', 'Western Bicutan'],
            'Pasig City' => ['Bagong Ilog', 'Kapitolyo', 'Manggahan', 'Oranbo', 'Rosario', 'San Antonio', 'Santolan', 'Ugong'],
            'Manila' => ['Binondo', 'Ermita', 'Intramuros', 'Malate', 'Paco', 'Quiapo', 'Sampaloc', 'San Miguel', 'Santa Cruz', 'Tondo'],
            'Mandaluyong City' => ['Addition Hills', 'Barangka Drive', 'Highway Hills', 'Plainview', 'Wack-Wack Greenhills'],
            'Muntinlupa City' => ['Alabang', 'Ayala Alabang', 'Bayanan', 'Cupang', 'Poblacion', 'Putatan', 'Sucat'],
            'Parañaque City' => ['Baclaran', 'BF Homes', 'Don Bosco', 'Moonwalk', 'San Antonio', 'Sucat', 'Tambo'],
            'Pasay City' => ['Baclaran', 'Malibay', 'San Isidro', 'San Rafael', 'Villamor'],
            'San Juan City' => ['Addition Hills', 'Greenhills', 'Kabayanan', 'Little Baguio', 'Salapan'],
            'Marikina City' => ['Barangka', 'Concepcion Uno', 'Fortune', 'Marikina Heights', 'San Roque', 'Sto. Niño'],
            'Caloocan City' => ['Bagong Silang', 'Grace Park East', 'Grace Park West', 'Maypajo', 'Sangandaan'],
            'Las Piñas City' => ['Almanza Uno', 'BF International Village', 'Pamplona Tres', 'Pilar', 'Talon Uno'],
            'Valenzuela City' => ['Dalandanan', 'Gen. T. de Leon', 'Karuhatan', 'Malinta', 'Marulas'],
        ],
        'Misamis Oriental' => [
            'Cagayan de Oro City' => ['Agusan', 'Balulang', 'Bayabas', 'Bonbon', 'Bugo', 'Bulua', 'Camaman-an', 'Canitoan', 'Carmen', 'Consolacion', 'Cugman', 'Gusa', 'Indahag', 'Iponan', 'Kauswagan', 'Lapasan', 'Lumbia', 'Macabalan', 'Macasandig', 'Nazareth', 'Pagatpat', 'Patag', 'Puerto', 'Puntod', 'Tablon', 'Taglimao', 'Tignapoloan'],
            'El Salvador City' => ['Amor', 'Bolobolo', 'Cogon', 'Molugan', 'Poblacion', 'Sinaloc', 'Taytay'],
            'Gingoog City' => ['Agay-ayan', 'Anakan', 'Lunao', 'Odiongan', 'Poblacion', 'San Juan'],
            'Opol' => ['Awang', 'Barra', 'Bonbon', 'Igpit', 'Luyong Bonbon', 'Poblacion', 'Taboc'],
            'Tagoloan' => ['Baluarte', 'Casinglot', 'Gracia', 'Mohon', 'Natumolan', 'Poblacion', 'Santa Ana'],
            'Villanueva' => ['Balacanas', 'Dayawan', 'Katipunan', 'Looc', 'Poblacion', 'San Martin'],
        ],
        'Zamboanga del Sur' => [
            'Zamboanga City' => ['Ayala', 'Baliwasan', 'Boalan', 'Camino Nuevo', 'Canelar', 'Divisoria', 'Guiwan', 'Mercedes', 'Pasonanca', 'Putik', 'San Jose Gusu', 'San Roque', 'Santa Maria', 'Tetuan', 'Tumaga'],
            'Pagadian City' => ['Balangasan', 'Buenavista', 'Dao', 'Gatas', 'Kawit', 'San Jose', 'San Pedro', 'Santiago', 'Tuburan'],
        ],
        'Cebu' => [
            'Cebu City' => ['Apas', 'Banilad', 'Capitol Site', 'Guadalupe', 'Kamputhaw', 'Kasambagan', 'Lahug', 'Mabolo', 'Nasipit', 'Pardo', 'Talamban'],
            'Mandaue City' => ['Alang-Alang', 'Banilad', 'Cabancalan', 'Centro', 'Guizo', 'Subangdaku', 'Tipolo'],
            'Lapu-Lapu City' => ['Agus', 'Basak', 'Gun-ob', 'Mactan', 'Maribago', 'Pajo', 'Poblacion', 'Pusok'],
            'Talisay City' => ['Biasong', 'Bulacao', 'Dumlog', 'Lawaan I', 'Linao', 'Poblacion', 'Tabunok'],
        ],
        'Davao del Sur' => [
            'Davao City' => ['Agdao', 'Bajada', 'Barangay 40-D', 'Buhangin', 'Catalunan Grande', 'Ecoland', 'Lanang', 'Ma-a', 'Matina Crossing', 'Poblacion', 'Talomo', 'Toril'],
            'Digos City' => ['Aplaya', 'Colorado', 'Dulangan', 'San Jose', 'Tres de Mayo', 'Zone 1', 'Zone 2', 'Zone 3'],
        ],
        'Cavite' => [
            'Bacoor City' => ['Alima', 'Aniban I', 'Habay I', 'Mambog I', 'Molino I', 'Molino III', 'Niog I', 'Talaba I'],
            'Dasmariñas City' => ['Burol', 'Langkaan I', 'Paliparan I', 'Salawag', 'Salitran I', 'Sampaloc I', 'Zone I'],
            'Imus City' => ['Alapan I-A', 'Anabu I-A', 'Bayan Luma I', 'Bucandala I', 'Malagasang I-A', 'Tanzang Luma I'],
            'Tagaytay City' => ['Asisan', 'Kaybagal South', 'Maharlika East', 'Maitim 2nd East', 'Mendez Crossing East', 'San Jose', 'Silang Junction North'],
        ],
        'Laguna' => [
            'Calamba City' => ['Bagong Kalsada', 'Bucal', 'Canlubang', 'Halang', 'Pansol', 'Parian', 'Real'],
            'Santa Rosa City' => ['Balibago', 'Dita', 'Don Jose', 'Ibaba', 'Macabling', 'Market Area', 'Tagapo'],
            'Biñan City' => ['Canlalay', 'Dela Paz', 'Malaban', 'Platero', 'Poblacion', 'San Antonio', 'Sto. Domingo'],
        ],
        'Bulacan' => [
            'Malolos City' => ['Anilao', 'Atlag', 'Babatnin', 'Bagna', 'Catmon', 'Guinhawa', 'Mojon', 'Sumapang Matanda'],
            'Meycauayan City' => ['Bancal', 'Banga', 'Calvario', 'Camalig', 'Iba', 'Malhacan', 'Pandayan', 'Saluysoy'],
            'San Jose del Monte City' => ['Assumption', 'Bagong Buhay', 'Francisco Homes', 'Gaya-Gaya', 'Muzon', 'Tungkong Mangga'],
        ],
        'Rizal' => [
            'Antipolo City' => ['Bagong Nayon', 'Beverly Hills', 'Cupang', 'Dalig', 'Dela Paz', 'Mambugan', 'Mayamot', 'San Roque'],
            'Cainta' => ['San Andres', 'San Isidro', 'San Juan', 'San Roque', 'Santa Rosa', 'Santo Domingo', 'Santo Niño'],
            'Taytay' => ['Dolores', 'Muzon', 'San Isidro', 'San Juan', 'Santa Ana'],
        ],
        'Pampanga' => [
            'Angeles City' => ['Anunas', 'Balibago', 'Cutcut', 'Lourdes North West', 'Malabanias', 'Pampang', 'Pulung Maragul', 'Santo Rosario'],
            'San Fernando City' => ['Baliti', 'Del Pilar', 'Dolores', 'San Agustin', 'San Jose', 'Sindalan', 'Telabastagan'],
        ],
        'Iloilo' => [
            'Iloilo City' => ['Arevalo', 'City Proper', 'Jaro', 'La Paz', 'Lapuz', 'Mandurriao', 'Molo'],
        ],
        'Benguet' => [
            'Baguio City' => ['Burnham-Legarda', 'Camp 7', 'City Camp Central', 'Irisan', 'Loakan Proper', 'Mines View Park', 'Pacdal', 'Session Road Area'],
        ],
    ];

    /**
     * Built-in major streets per city + common Philippine street names (A-Z coverage)
     * for instant 1-letter type-ahead suggestions.
     *
     * @var array<string, list<string>>
     */
    private const FALLBACK_STREETS_BY_CITY = [
        'Cagayan de Oro City' => [
            'Abellanosa Street', 'Aguinaldo Street', 'Akut Street', 'Apolinar Velez Street',
            'Burgos Street', 'C.M. Recto Avenue', 'Capistrano Street', 'Chavez Street', 'Corrales Avenue',
            'Daumar Street', 'Del Pilar Street', 'Dolores Street', 'Don Apolinar Velez Street',
            'Echem Street', 'Fernandez Street', 'Gaerlan Street', 'Gomez Street', 'Gusa Highway',
            'Hayes Street', 'J.R. Borja Street', 'Julio Pacana Street', 'Kauswagan Highway',
            'Lapasan Highway', 'Limketkai Drive', 'Luna Street', 'Mabini Street', 'Macapagal Drive',
            'Masterson Avenue', 'Max Suniel Street', 'Montalban Street', 'Mortola Street',
            'Nacalaban Street', 'National Highway', 'Neri Street', 'Nightingale Street',
            'Osmeña Street', 'Pabayo Street', 'Pacana Street', 'Pelaez Boulevard',
            'Quirino Street', 'R.N. Abejuela Street', 'Ramonal Street', 'Rizal Street', 'Rodolfo N. Pelaez Boulevard',
            'San Agustin Street', 'Seriña Street', 'Tiano Brothers Street', 'Tirso Neri Street',
            'Uptown Boulevard', 'Vamenta Boulevard', 'Velez Street', 'Villarin Street',
            'William Masterson Avenue', 'Xavier Avenue', 'Yacapin Street', 'Zamora Street',
        ],
        'Quezon City' => [
            'Anonas Street', 'Aurora Boulevard', 'Banawe Street', 'Commonwealth Avenue', 'Congressional Avenue',
            'Del Monte Avenue', 'E. Rodriguez Sr. Avenue', 'East Avenue', 'EDSA', 'Elliptical Road',
            'Gilmore Avenue', 'Kamias Road', 'Kamuning Road', 'Katipunan Avenue', 'Maginhawa Street',
            'Matalino Street', 'Mindanao Avenue', 'Mother Ignacia Avenue', 'N. Domingo Street', 'North Avenue',
            'Panay Avenue', 'Quezon Avenue', 'Quirino Highway', 'Regalado Avenue', 'Roosevelt Avenue',
            'Scout Borromeo Street', 'Scout Gandia Street', 'Scout Tobias Street', 'Sgt. Esguerra Avenue',
            'Timog Avenue', 'Tomas Morato Avenue', 'Visayas Avenue', 'West Avenue', 'White Plains Avenue',
        ],
        'Makati City' => [
            'Amorsolo Street', 'Arnaiz Avenue', 'Ayala Avenue', 'Buendia Avenue', 'Chino Roces Avenue',
            'Dela Rosa Street', 'EDSA', 'Estrella Street', 'Gil Puyat Avenue', 'H.V. Dela Costa Street',
            'J.P. Rizal Avenue', 'Jupiter Street', 'Kalayaan Avenue', 'Legazpi Street', 'Leviste Street',
            'Makati Avenue', 'Metropolitan Avenue', 'Nicanor Garcia Street', 'Osmeña Highway',
            'P. Burgos Street', 'Paseo de Roxas', 'Pasong Tamo', 'Rada Street', 'Rockwell Drive',
            'Rufino Street', 'Sacramento Street', 'Salcedo Street', 'Tordillas Street', 'Valero Street', 'Zobel Roxas Street',
        ],
        'Taguig City' => [
            '5th Avenue', '11th Avenue', '26th Street', '32nd Street', 'Bayani Road', 'Bonifacio Boulevard',
            'C-5 Road', 'Cayetano Boulevard', 'Forbestown Road', 'High Street', 'Kalayaan Avenue',
            'Lawton Avenue', 'Levi Mariano Avenue', 'McKinley Parkway', 'McKinley Road', 'M.L. Quezon Street',
            'N.P. Cruz Street', 'Parkway Drive', 'Rizal Drive', 'Sampaguita Street', 'University Parkway',
        ],
        'Manila' => [
            'A. Mabini Street', 'Adriatico Street', 'Blumentritt Road', 'C.M. Recto Avenue', 'Dapitan Street',
            'Dimasalang Street', 'España Boulevard', 'Escolta Street', 'F. Hidalgo Street', 'Juan Luna Street',
            'Kalaw Avenue', 'Lacson Avenue', 'Legarda Street', 'M.H. Del Pilar Street', 'Nagtahan Street',
            'Nicanor Reyes Street', 'Ongpin Street', 'P. Noval Street', 'Padre Faura Street', 'Pedro Gil Street',
            'Quirino Avenue', 'Rizal Avenue', 'Roxas Boulevard', 'San Marcelino Street', 'Taft Avenue', 'U.N. Avenue', 'Vito Cruz Street',
        ],
        'Pasig City' => [
            'Amang Rodriguez Avenue', 'C. Raymundo Avenue', 'Caruncho Avenue', 'Dr. Sixto Antonio Avenue',
            'Emerald Avenue', 'F. Ortigas Jr. Road', 'Julia Vargas Avenue', 'Mercedes Avenue', 'Meralco Avenue',
            'N. Cruz Street', 'Ortigas Avenue', 'Pioneer Street', 'Sandoval Avenue', 'Shaw Boulevard', 'West Capitol Drive',
        ],
        'Cebu City' => [
            'A.S. Fortuna Street', 'Archbishop Reyes Avenue', 'B. Rodriguez Street', 'Colon Street',
            'D. Jakosalem Street', 'Escario Street', 'F. Cabahug Street', 'F. Ramos Street', 'General Maxilom Avenue',
            'Gorordo Avenue', 'Gov. M. Cuenco Avenue', 'J. Llorente Street', 'Juan Luna Avenue', 'Katipunan Street',
            'M.J. Cuenco Avenue', 'Mango Avenue', 'N. Bacalso Avenue', 'N. Escario Street', 'Osmeña Boulevard',
            'P. Del Rosario Street', 'Pope John Paul II Avenue', 'Rizal Avenue', 'Sanciangko Street', 'Salinas Drive', 'V. Rama Avenue',
        ],
        'Davao City' => [
            'A. Pichon Street', 'Bajada Road', 'Bolton Street', 'C.M. Recto Street', 'Cabaguio Avenue',
            'Dacudao Avenue', 'Ecoland Drive', 'F. Torres Street', 'Ilustre Street', 'J.P. Laurel Avenue',
            'Lizada Street', 'Ma-a Road', 'McArthur Highway', 'N. Torres Street', 'Ponciano Reyes Street',
            'Quimpo Boulevard', 'Quirino Avenue', 'R. Castillo Street', 'Roxas Avenue', 'San Pedro Street', 'Uyanguren Street',
        ],
        'Zamboanga City' => [
            'Alejo Alvarez Street', 'ateneo Avenue', 'Campaner Street', 'Canelar Moret Road', 'Don Alfaro Street',
            'Gov. Camins Avenue', 'Gov. Lim Avenue', 'Gov. Ramos Avenue', 'guiwan Highway', 'J.S. Alano Street',
            'La Purisima Street', 'Mayor Jaldon Street', 'MCLL Highway', 'Nunez Street', 'Pilar Street',
            'R.T. Lim Boulevard', 'San Jose Road', 'Tetuan Highway', 'Valderrosa Street', 'Veterans Avenue', 'Zamboanga West Coast Road',
        ],
    ];

    /**
     * Common Philippine street names covering A-Z for cities without a dedicated street catalog.
     *
     * @var list<string>
     */
    private const COMMON_PH_STREETS = [
        'A. Bonifacio Street', 'A. Mabini Street', 'Acacia Street', 'Aguinaldo Highway', 'Aguinaldo Street',
        'Balagtas Street', 'Banaba Street', 'Bonifacio Street', 'Burgos Street',
        'C.M. Recto Avenue', 'Camia Street', 'Circumferential Road', 'Corrales Avenue',
        'Dahlia Street', 'Del Pilar Street', 'Don Bosco Street',
        'E. Rodriguez Avenue', 'East Service Road', 'EDSA',
        'F. Blumentritt Street', 'F. Ramos Street', 'First Street',
        'G. Araneta Avenue', 'General Luna Street', 'Gomez Street', 'Gumamela Street',
        'Harrison Road', 'Hayes Street', 'Highway 1',
        'Ilang-Ilang Street', 'Independence Street',
        'J.P. Laurel Avenue', 'J.P. Rizal Street', 'J.R. Borja Street', 'Jacinto Street', 'Jasmin Street',
        'Kalayaan Avenue', 'Kamagong Street', 'Katipunan Avenue',
        'Lakandula Street', 'Lapu-Lapu Street', 'Legazpi Street', 'Lopez Jaena Street', 'Luna Street',
        'M.H. Del Pilar Street', 'Mabini Street', 'MacArthur Highway', 'Macapagal Boulevard', 'Magallanes Street', 'Magsaysay Avenue', 'Maharlika Highway', 'Main Street', 'Malvar Street', 'Molave Street',
        'N. Bacalso Avenue', 'N. Domingo Street', 'Narra Street', 'National Highway', 'National Road', 'Neri Street', 'North Avenue',
        'Orchid Street', 'Ortigas Avenue', 'Osmeña Boulevard', 'Osmeña Street',
        'P. Burgos Street', 'P. Gomez Street', 'P. Zamora Street', 'Pabayo Street', 'Palma Street', 'Pioneer Street', 'Plaridel Street', 'Poblacion Road',
        'Quezon Avenue', 'Quezon Boulevard', 'Quirino Avenue', 'Quirino Highway',
        'Rizal Avenue', 'Rizal Street', 'Rosal Street', 'Roxas Avenue', 'Roxas Boulevard',
        'Sampaguita Street', 'San Isidro Street', 'San Jose Street', 'San Juan Street', 'San Miguel Street', 'San Pedro Street', 'San Roque Street', 'Santa Cruz Street', 'Santo Niño Street', 'Shaw Boulevard',
        'Taft Avenue', 'Talisay Street', 'Tandag Road', 'Tiano Brothers Street',
        'U.N. Avenue', 'University Avenue',
        'V. Luna Avenue', 'Vamenta Boulevard', 'Velez Street', 'Veterans Avenue',
        'Wack-Wack Road', 'West Avenue', 'West Service Road',
        'Xavier Avenue', 'Xavier Street',
        'Yacapin Street', 'Yakal Street',
        'Zamora Street', 'Zobel Street',
    ];

    /**
     * Search Philippine provinces.
     *
     * @return list<array{code: string|null, name: string, source: string}>
     */
    public function searchProvinces(string $query = '', int $limit = 30): array
    {
        $all = $this->getAllProvinces();
        $term = mb_strtolower(trim($query));

        $filtered = array_values(array_filter($all, static function (array $item) use ($term): bool {
            return $term === '' || str_contains(mb_strtolower($item['name']), $term);
        }));

        usort($filtered, static function (array $a, array $b) use ($term): int {
            if ($term !== '') {
                $aStarts = str_starts_with(mb_strtolower($a['name']), $term) ? 0 : 1;
                $bStarts = str_starts_with(mb_strtolower($b['name']), $term) ? 0 : 1;
                if ($aStarts !== $bStarts) {
                    return $aStarts <=> $bStarts;
                }
            }

            return strcmp($a['name'], $b['name']);
        });

        return array_slice($filtered, 0, max(1, $limit));
    }

    /**
     * Search Philippine cities / municipalities within a province.
     *
     * @return list<array{code: string|null, name: string, province: string, source: string}>
     */
    public function searchCities(string $provinceName, string $query = '', int $limit = 40): array
    {
        $cleanProvince = trim($provinceName);
        if ($cleanProvince === '') {
            return [];
        }

        $all = $this->getCitiesForProvince($cleanProvince);
        $term = mb_strtolower(trim($query));

        $filtered = array_values(array_filter($all, static function (array $item) use ($term): bool {
            return $term === '' || str_contains(mb_strtolower($item['name']), $term);
        }));

        usort($filtered, static function (array $a, array $b) use ($term): int {
            if ($term !== '') {
                $aStarts = str_starts_with(mb_strtolower($a['name']), $term) ? 0 : 1;
                $bStarts = str_starts_with(mb_strtolower($b['name']), $term) ? 0 : 1;
                if ($aStarts !== $bStarts) {
                    return $aStarts <=> $bStarts;
                }
            }

            return strcmp($a['name'], $b['name']);
        });

        return array_slice($filtered, 0, max(1, $limit));
    }

    /**
     * Search Philippine barangays within a city/municipality (or across a province / nationwide when city is not yet selected).
     *
     * @return list<array{code: string|null, name: string, city: string, province: string, source: string, subtitle?: string}>
     */
    public function searchBarangays(string $cityName, ?string $provinceName = null, string $query = '', int $limit = 50): array
    {
        $cleanCity = trim($cityName);
        $cleanProvince = $provinceName !== null ? trim($provinceName) : '';
        $rawTerm = mb_strtolower(trim($query));
        $term = preg_replace('/^(?:barangay|brgy\.?)\s+/iu', '', $rawTerm) ?? $rawTerm;
        $term = trim($term);

        if ($cleanCity !== '') {
            $all = $this->getBarangaysForCity($cleanCity, $cleanProvince !== '' ? $cleanProvince : null);
        } elseif ($cleanProvince !== '') {
            $all = $this->getBarangaysForProvince($cleanProvince);
        } elseif ($term !== '') {
            $all = $this->getAllKnownBarangays();
        } else {
            return [];
        }

        $filtered = array_values(array_filter($all, static function (array $item) use ($term): bool {
            return $term === '' || str_contains(mb_strtolower($item['name']), $term);
        }));

        $this->sortLocationMatches($filtered, $term);

        return array_slice($filtered, 0, max(1, $limit));
    }

    /**
     * Search Philippine street names scoped by city/province/barangay with instant 1-letter matching.
     *
     * @return list<array{name: string, city: string|null, province: string|null, source: string, subtitle?: string}>
     */
    public function searchStreets(
        ?string $cityName = null,
        ?string $provinceName = null,
        ?string $barangayName = null,
        string $query = '',
        int $limit = 40,
    ): array {
        $cleanCity = $cityName !== null ? trim($cityName) : '';
        $cleanProvince = $provinceName !== null ? trim($provinceName) : '';
        $cleanBarangay = $barangayName !== null ? trim($barangayName) : '';
        $term = mb_strtolower(trim($query));

        $byName = [];

        // 1. Existing clean street names from saved addresses in the database (priority 0 = local match)
        $dbQuery = DB::table('addresses as a')
            ->join('barangays as b', 'b.barangay_id', '=', 'a.barangay_id')
            ->join('cities as c', 'c.city_id', '=', 'b.city_id')
            ->join('provinces as p', 'p.province_id', '=', 'c.province_id')
            ->whereNotNull('a.street')
            ->where('a.street', '!=', '');

        if ($cleanCity !== '') {
            $dbQuery->where('c.city_name', $cleanCity);
        } elseif ($cleanProvince !== '') {
            $dbQuery->where('p.province_name', $cleanProvince);
        }

        if ($cleanBarangay !== '') {
            $dbQuery->orderByRaw('CASE WHEN b.barangay_name = ? THEN 0 ELSE 1 END', [$cleanBarangay]);
        }

        $dbRows = $dbQuery
            ->select(['a.street', 'c.city_name', 'p.province_name'])
            ->limit(150)
            ->get();

        foreach ($dbRows as $row) {
            $streetName = $this->extractCleanStreetName((string) $row->street);
            if ($streetName === '') {
                continue;
            }
            $key = mb_strtolower($streetName);
            if (! isset($byName[$key])) {
                $byName[$key] = [
                    'name' => $streetName,
                    'city' => (string) $row->city_name,
                    'province' => (string) $row->province_name,
                    'source' => 'database',
                    '_scope_priority' => 0,
                ];
            }
        }

        // 2. City-specific curated street directory
        if ($cleanCity !== '') {
            foreach (self::FALLBACK_STREETS_BY_CITY as $catalogCity => $streets) {
                if ($this->citiesMatch($catalogCity, $cleanCity)) {
                    foreach ($streets as $streetName) {
                        $key = mb_strtolower($streetName);
                        if (! isset($byName[$key])) {
                            $byName[$key] = [
                                'name' => $streetName,
                                'city' => $catalogCity,
                                'province' => $cleanProvince !== '' ? $cleanProvince : null,
                                'source' => 'city-directory',
                                '_scope_priority' => 0,
                            ];
                        }
                    }
                }
            }
        } elseif ($cleanProvince !== '') {
            foreach (self::FALLBACK_HIERARCHY as $prov => $cities) {
                if (mb_strtolower($prov) === mb_strtolower($cleanProvince)) {
                    foreach (array_keys($cities) as $cName) {
                        foreach (self::FALLBACK_STREETS_BY_CITY[$cName] ?? [] as $streetName) {
                            $key = mb_strtolower($streetName);
                            if (! isset($byName[$key])) {
                                $byName[$key] = [
                                    'name' => $streetName,
                                    'city' => $cName,
                                    'province' => $prov,
                                    'source' => 'province-directory',
                                    'subtitle' => $cName,
                                    '_scope_priority' => 1,
                                ];
                            }
                        }
                    }
                }
            }
        } else {
            // No city/province chosen yet: include city directories when user types >= 1 letter
            foreach (self::FALLBACK_STREETS_BY_CITY as $catalogCity => $streets) {
                foreach ($streets as $streetName) {
                    $key = mb_strtolower($streetName);
                    if (! isset($byName[$key])) {
                        $byName[$key] = [
                            'name' => $streetName,
                            'city' => $catalogCity,
                            'province' => null,
                            'source' => 'city-directory',
                            '_scope_priority' => 1,
                        ];
                    }
                }
            }
        }

        // 3. Common Philippine streets (A-Z coverage in every municipality)
        foreach (self::COMMON_PH_STREETS as $streetName) {
            $key = mb_strtolower($streetName);
            if (! isset($byName[$key])) {
                $byName[$key] = [
                    'name' => $streetName,
                    'city' => $cleanCity !== '' ? $cleanCity : null,
                    'province' => $cleanProvince !== '' ? $cleanProvince : null,
                    'source' => 'common-ph',
                    '_scope_priority' => 2,
                ];
            }
        }

        $candidates = array_values(array_filter($byName, static function (array $item) use ($term): bool {
            return $term === '' || str_contains(mb_strtolower($item['name']), $term);
        }));

        usort($candidates, function (array $a, array $b) use ($term): int {
            if ($term !== '') {
                $rankA = $this->computeMatchRank(mb_strtolower($a['name']), $term);
                $rankB = $this->computeMatchRank(mb_strtolower($b['name']), $term);
                if ($rankA !== $rankB) {
                    return $rankA <=> $rankB;
                }
            }

            $scopeDiff = ($a['_scope_priority'] ?? 2) <=> ($b['_scope_priority'] ?? 2);
            if ($scopeDiff !== 0) {
                return $scopeDiff;
            }

            return strcmp($a['name'], $b['name']);
        });

        $sliced = array_slice($candidates, 0, max(1, $limit));

        return array_map(static function (array $item): array {
            unset($item['_scope_priority']);

            return $item;
        }, $sliced);
    }

    /**
     * Strip leading house/unit/block numbers from legacy combined street lines so suggestions stay clean street names.
     */
    private function extractCleanStreetName(string $rawStreet): string
    {
        $clean = trim($rawStreet);
        if ($clean === '') {
            return '';
        }

        // Remove leading patterns like "#123 ", "123-A ", "Unit 4B, ", "Blk 2 Lot 5 "
        $stripped = preg_replace(
            '/^(?:(?:unit|rm|room|bldg|building|door|apt)\s+[\w\-]+,?\s+|(?:blk|block)\s*\d+\s*(?:lot\s*\d+)?,?\s+|#?\d+[a-zA-Z]?(?:-\d+[a-zA-Z]?)?,?\s+)+/iu',
            '',
            $clean,
        );

        $result = trim((string) ($stripped ?? $clean), " \t\n\r\0\x0B,-");

        return mb_strlen($result) >= 3 ? $result : '';
    }

    private function computeMatchRank(string $lowerName, string $term): int
    {
        if ($term === '') {
            return 0;
        }
        if ($lowerName === $term) {
            return 0;
        }
        if (str_starts_with($lowerName, $term)) {
            return 1;
        }
        $words = preg_split('/[\s.\-\/]+/u', $lowerName) ?: [];
        foreach ($words as $word) {
            if ($word !== '' && str_starts_with($word, $term)) {
                return 2;
            }
        }

        return 3;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function sortLocationMatches(array &$items, string $term): void
    {
        usort($items, function (array $a, array $b) use ($term): int {
            if ($term !== '') {
                $rankA = $this->computeMatchRank(mb_strtolower((string) $a['name']), $term);
                $rankB = $this->computeMatchRank(mb_strtolower((string) $b['name']), $term);
                if ($rankA !== $rankB) {
                    return $rankA <=> $rankB;
                }
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });
    }

    private function citiesMatch(string $a, string $b): bool
    {
        $normA = trim(str_replace(['city of ', ' city'], '', mb_strtolower($a)));
        $normB = trim(str_replace(['city of ', ' city'], '', mb_strtolower($b)));

        return $normA !== '' && $normA === $normB;
    }

    /**
     * @return list<array{code: string|null, name: string, city: string, province: string, source: string, subtitle: string}>
     */
    private function getBarangaysForProvince(string $provinceName): array
    {
        $results = [];
        foreach (self::FALLBACK_HIERARCHY as $prov => $cities) {
            if (mb_strtolower($prov) !== mb_strtolower($provinceName)) {
                continue;
            }
            foreach ($cities as $cName => $barangays) {
                foreach ($barangays as $bName) {
                    $key = mb_strtolower($bName . '|' . $cName);
                    $results[$key] = [
                        'code' => null,
                        'name' => $bName,
                        'city' => $cName,
                        'province' => $prov,
                        'subtitle' => $cName,
                        'source' => 'fallback',
                    ];
                }
            }
        }

        $dbRows = DB::table('barangays')
            ->join('cities', 'cities.city_id', '=', 'barangays.city_id')
            ->join('provinces', 'provinces.province_id', '=', 'cities.province_id')
            ->where('provinces.province_name', $provinceName)
            ->select('barangays.barangay_name', 'cities.city_name', 'provinces.province_name')
            ->limit(300)
            ->get();

        foreach ($dbRows as $row) {
            $bName = trim((string) $row->barangay_name);
            $cName = trim((string) $row->city_name);
            if ($bName === '' || $cName === '') {
                continue;
            }
            $key = mb_strtolower($bName . '|' . $cName);
            if (! isset($results[$key])) {
                $results[$key] = [
                    'code' => null,
                    'name' => $bName,
                    'city' => $cName,
                    'province' => (string) $row->province_name,
                    'subtitle' => $cName,
                    'source' => 'database',
                ];
            }
        }

        return array_values($results);
    }

    /**
     * @return list<array{code: string|null, name: string, city: string, province: string, source: string, subtitle: string}>
     */
    private function getAllKnownBarangays(): array
    {
        $results = [];
        foreach (self::FALLBACK_HIERARCHY as $prov => $cities) {
            foreach ($cities as $cName => $barangays) {
                foreach ($barangays as $bName) {
                    $key = mb_strtolower($bName . '|' . $cName . '|' . $prov);
                    $results[$key] = [
                        'code' => null,
                        'name' => $bName,
                        'city' => $cName,
                        'province' => $prov,
                        'subtitle' => "{$cName}, {$prov}",
                        'source' => 'fallback',
                    ];
                }
            }
        }

        $dbRows = DB::table('barangays')
            ->join('cities', 'cities.city_id', '=', 'barangays.city_id')
            ->join('provinces', 'provinces.province_id', '=', 'cities.province_id')
            ->select('barangays.barangay_name', 'cities.city_name', 'provinces.province_name')
            ->limit(300)
            ->get();

        foreach ($dbRows as $row) {
            $bName = trim((string) $row->barangay_name);
            $cName = trim((string) $row->city_name);
            $pName = trim((string) $row->province_name);
            if ($bName === '' || $cName === '') {
                continue;
            }
            $key = mb_strtolower($bName . '|' . $cName . '|' . $pName);
            if (! isset($results[$key])) {
                $results[$key] = [
                    'code' => null,
                    'name' => $bName,
                    'city' => $cName,
                    'province' => $pName,
                    'subtitle' => $pName !== '' ? "{$cName}, {$pName}" : $cName,
                    'source' => 'database',
                ];
            }
        }

        return array_values($results);
    }

    /**
     * @return list<array{code: string|null, name: string, source: string}>
     */
    private function getAllProvinces(): array
    {
        $byName = [];

        foreach (array_keys(self::FALLBACK_HIERARCHY) as $name) {
            $byName[mb_strtolower($name)] = [
                'code' => $name === 'Metro Manila' ? 'NCR' : null,
                'name' => $name,
                'source' => 'fallback',
            ];
        }

        // Merge PSGC API provinces (cached)
        $psgcProvinces = $this->fetchPsgcProvinces();
        foreach ($psgcProvinces as $prov) {
            $name = trim((string) ($prov['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $byName[mb_strtolower($name)] = [
                'code' => (string) ($prov['code'] ?? ''),
                'name' => $name,
                'source' => 'psgc',
            ];
        }

        // Merge local DB provinces
        $dbProvinces = DB::table('provinces')->select('province_name')->get();
        foreach ($dbProvinces as $row) {
            $name = trim((string) $row->province_name);
            if ($name !== '' && ! isset($byName[mb_strtolower($name)])) {
                $byName[mb_strtolower($name)] = [
                    'code' => null,
                    'name' => $name,
                    'source' => 'database',
                ];
            }
        }

        return array_values($byName);
    }

    /**
     * @return list<array{code: string|null, name: string, province: string, source: string}>
     */
    private function getCitiesForProvince(string $provinceName): array
    {
        $byName = [];

        // Fallback match (case-insensitive)
        foreach (self::FALLBACK_HIERARCHY as $prov => $cities) {
            if (mb_strtolower($prov) === mb_strtolower($provinceName)) {
                foreach (array_keys($cities) as $cityName) {
                    $byName[mb_strtolower($cityName)] = [
                        'code' => null,
                        'name' => $cityName,
                        'province' => $prov,
                        'source' => 'fallback',
                    ];
                }
            }
        }

        // PSGC API match
        $psgcCities = $this->fetchPsgcCities($provinceName);
        foreach ($psgcCities as $city) {
            $name = trim((string) ($city['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $byName[mb_strtolower($name)] = [
                'code' => (string) ($city['code'] ?? ''),
                'name' => $name,
                'province' => $provinceName,
                'source' => 'psgc',
            ];
        }

        // Database cities for this province
        $dbCities = DB::table('cities')
            ->join('provinces', 'provinces.province_id', '=', 'cities.province_id')
            ->where('provinces.province_name', $provinceName)
            ->select('cities.city_name')
            ->get();

        foreach ($dbCities as $row) {
            $name = trim((string) $row->city_name);
            if ($name !== '' && ! isset($byName[mb_strtolower($name)])) {
                $byName[mb_strtolower($name)] = [
                    'code' => null,
                    'name' => $name,
                    'province' => $provinceName,
                    'source' => 'database',
                ];
            }
        }

        return array_values($byName);
    }

    /**
     * @return list<array{code: string|null, name: string, city: string, province: string, source: string}>
     */
    private function getBarangaysForCity(string $cityName, ?string $provinceName): array
    {
        $byName = [];
        $resolvedProvince = $provinceName ?? '';

        // Fallback match
        foreach (self::FALLBACK_HIERARCHY as $prov => $cities) {
            if ($provinceName !== null && mb_strtolower($prov) !== mb_strtolower($provinceName)) {
                continue;
            }
            foreach ($cities as $cName => $barangays) {
                if (mb_strtolower($cName) === mb_strtolower($cityName)) {
                    $resolvedProvince = $prov;
                    foreach ($barangays as $bName) {
                        $byName[mb_strtolower($bName)] = [
                            'code' => null,
                            'name' => $bName,
                            'city' => $cName,
                            'province' => $prov,
                            'source' => 'fallback',
                        ];
                    }
                }
            }
        }

        // PSGC API match
        $psgcBarangays = $this->fetchPsgcBarangays($cityName, $provinceName);
        foreach ($psgcBarangays as $bgy) {
            $name = trim((string) ($bgy['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $byName[mb_strtolower($name)] = [
                'code' => (string) ($bgy['code'] ?? ''),
                'name' => $name,
                'city' => $cityName,
                'province' => $resolvedProvince,
                'source' => 'psgc',
            ];
        }

        // Database barangays for this city
        $query = DB::table('barangays')
            ->join('cities', 'cities.city_id', '=', 'barangays.city_id')
            ->join('provinces', 'provinces.province_id', '=', 'cities.province_id')
            ->where('cities.city_name', $cityName);

        if ($provinceName !== null && $provinceName !== '') {
            $query->where('provinces.province_name', $provinceName);
        }

        $dbBarangays = $query->select('barangays.barangay_name', 'provinces.province_name')->get();
        foreach ($dbBarangays as $row) {
            $name = trim((string) $row->barangay_name);
            if ($name !== '' && ! isset($byName[mb_strtolower($name)])) {
                $byName[mb_strtolower($name)] = [
                    'code' => null,
                    'name' => $name,
                    'city' => $cityName,
                    'province' => $row->province_name,
                    'source' => 'database',
                ];
            }
        }

        return array_values($byName);
    }

    /**
     * Cache only successful, non-empty PSGC responses for 24 hours.
     *
     * @param  callable(): list<array<string, mixed>>  $fetcher
     * @return list<array<string, mixed>>
     */
    private function rememberNonEmpty(string $cacheKey, callable $fetcher): array
    {
        if (app()->environment('testing') && $this->skipExternalInTesting) {
            return [];
        }

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }

        $result = $fetcher();
        if (is_array($result) && $result !== []) {
            Cache::put($cacheKey, $result, self::CACHE_TTL_SECONDS);

            return $result;
        }

        return [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchPsgcProvinces(): array
    {
        $baseUrl = rtrim((string) env('PSGC_API_BASE_URL', 'https://psgc.gitlab.io/api'), '/');

        return $this->rememberNonEmpty('psgc:provinces', static function () use ($baseUrl): array {
            try {
                $response = Http::timeout(6)->acceptJson()->get("{$baseUrl}/provinces/");
                if ($response->successful() && is_array($response->json())) {
                    return $response->json();
                }
            } catch (\Throwable) {
                // Fall back silently to local dataset
            }

            return [];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchPsgcCities(string $provinceName): array
    {
        $baseUrl = rtrim((string) env('PSGC_API_BASE_URL', 'https://psgc.gitlab.io/api'), '/');
        $cacheKey = 'psgc:cities:' . md5(mb_strtolower($provinceName));

        return $this->rememberNonEmpty($cacheKey, function () use ($baseUrl, $provinceName): array {
            try {
                if (in_array(mb_strtolower($provinceName), ['metro manila', 'ncr', 'national capital region'], true)) {
                    $response = Http::timeout(6)->acceptJson()->get("{$baseUrl}/regions/130000000/cities-municipalities/");
                    if ($response->successful() && is_array($response->json())) {
                        return $response->json();
                    }
                }

                $provinces = $this->fetchPsgcProvinces();
                $matched = null;
                foreach ($provinces as $p) {
                    if (mb_strtolower((string) ($p['name'] ?? '')) === mb_strtolower($provinceName)) {
                        $matched = $p;
                        break;
                    }
                }

                if ($matched && ! empty($matched['code'])) {
                    $response = Http::timeout(6)->acceptJson()->get("{$baseUrl}/provinces/{$matched['code']}/cities-municipalities/");
                    if ($response->successful() && is_array($response->json())) {
                        return $response->json();
                    }
                }
            } catch (\Throwable) {
                // Fall back silently
            }

            return [];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchPsgcBarangays(string $cityName, ?string $provinceName): array
    {
        $baseUrl = rtrim((string) env('PSGC_API_BASE_URL', 'https://psgc.gitlab.io/api'), '/');
        $cacheKey = 'psgc:barangays:' . md5(mb_strtolower(($provinceName ?? '') . '|' . $cityName));

        return $this->rememberNonEmpty($cacheKey, function () use ($baseUrl, $cityName, $provinceName): array {
            try {
                $cities = $provinceName ? $this->fetchPsgcCities($provinceName) : [];
                $matched = null;
                foreach ($cities as $c) {
                    if ($this->citiesMatch((string) ($c['name'] ?? ''), $cityName)) {
                        $matched = $c;
                        break;
                    }
                }

                // Fallback to all PSGC cities/municipalities so Highly Urbanized Cities (e.g. Cagayan de Oro, Cebu, Davao) match reliably
                if (! $matched) {
                    $allCities = $this->rememberNonEmpty('psgc:all-cities-municipalities', static function () use ($baseUrl): array {
                        try {
                            $res = Http::timeout(6)->acceptJson()->get("{$baseUrl}/cities-municipalities/");
                            if ($res->successful() && is_array($res->json())) {
                                return $res->json();
                            }
                        } catch (\Throwable) {
                            // Fall back silently
                        }

                        return [];
                    });

                    foreach ($allCities as $c) {
                        if ($this->citiesMatch((string) ($c['name'] ?? ''), $cityName)) {
                            $matched = $c;
                            break;
                        }
                    }
                }

                if ($matched && ! empty($matched['code'])) {
                    $response = Http::timeout(6)->acceptJson()->get("{$baseUrl}/cities-municipalities/{$matched['code']}/barangays/");
                    if ($response->successful() && is_array($response->json())) {
                        return $response->json();
                    }
                }
            } catch (\Throwable) {
                // Fall back silently
            }

            return [];
        });
    }
}
