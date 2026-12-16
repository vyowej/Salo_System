import { useCallback, useId } from 'react';
import locationApiService from '../../services/locationApiService';
import SearchableLocationInput from './SearchableLocationInput';
import { scrollFieldIntoView } from '../../hooks/useAnchoredDropdown';
import './PhilippineAddressFields.css';

/**
 * Standardized Philippine Address Hierarchy Fields:
 * 1. Country: Philippines (fixed)
 * 2. Province (searchable input)
 * 3. City / Municipality (searchable input, guided by Province)
 * 4. Barangay (searchable input with instant 1-letter suggestions)
 * 5. Street (searchable input with instant 1-letter suggestions)
 * 6. House / Building No. (separate manual input)
 * 7. Postal Code & Landmark (optional details)
 */
export default function PhilippineAddressFields({
  value = {},
  onChange,
  errors = {},
  showStreetAndDetails = true,
  requireBarangay = true,
  requireCity = true,
  requireHouseNumber = false,
  disabled = false,
}) {
  const fieldUid = useId();
  const province = value.province || '';
  const city = value.city || '';
  const barangay = value.barangay || '';
  const street = value.street || '';
  const houseNumber = value.houseNumber ?? value.house_number ?? '';

  const update = (patch) => {
    onChange?.({
      ...value,
      country: 'Philippines',
      ...patch,
    });
  };

  const fetchProvinces = useCallback(
    (q) => locationApiService.searchProvinces(q),
    [],
  );

  const fetchCities = useCallback(
    (q) => locationApiService.searchCities(province, q),
    [province],
  );

  const fetchBarangays = useCallback(
    (q) => locationApiService.searchBarangays(city, province, q),
    [city, province],
  );

  const fetchStreets = useCallback(
    (q) => locationApiService.searchStreets({ city, province, barangay, q }),
    [city, province, barangay],
  );

  return (
    <div className="salo-ph-fields">
      <div className="salo-ph-country-bar">
        <span>Country</span>
        <strong>Philippines (Default)</strong>
      </div>

      <div className="salo-ph-grid">
        <SearchableLocationInput
          label="Province"
          required
          value={province}
          placeholder="Search province (e.g. Metro Manila, Misamis Oriental)"
          disabled={disabled}
          error={errors.province}
          fetchSuggestions={fetchProvinces}
          onChangeText={(text) => update({ province: text })}
          onSelect={(name) => {
            if (name !== province) {
              update({ province: name, city: '', barangay: '' });
            }
          }}
        />

        <SearchableLocationInput
          label="City / Municipality"
          required={requireCity}
          value={city}
          placeholder={province ? `Search city in ${province}` : 'Select or type province first'}
          disabled={disabled}
          error={errors.city}
          fetchSuggestions={fetchCities}
          onChangeText={(text) => update({ city: text })}
          onSelect={(name) => {
            if (name !== city) {
              update({ city: name, barangay: '' });
            }
          }}
        />

        <SearchableLocationInput
          label="Barangay"
          required={requireBarangay}
          value={barangay}
          placeholder={city ? `Type 1+ letters for barangays in ${city}` : 'Type 1+ letters to search barangay'}
          disabled={disabled}
          error={errors.barangay}
          fetchSuggestions={fetchBarangays}
          onChangeText={(text) => update({ barangay: text })}
          onSelect={(name, item) => {
            const nextPatch = { barangay: name };
            if (!city && item?.city) {
              nextPatch.city = item.city;
            }
            if (!province && item?.province) {
              nextPatch.province = item.province;
            }
            update(nextPatch);
          }}
        />

        {showStreetAndDetails && (
          <>
            <SearchableLocationInput
              id="salo-ph-street"
              label="Street"
              required
              value={street}
              placeholder={city ? `Type 1+ letters for streets in ${city}` : 'e.g. Rizal Street, National Highway'}
              disabled={disabled}
              error={errors.street}
              fetchSuggestions={fetchStreets}
              onChangeText={(text) => update({ street: text })}
              onSelect={(name, item) => {
                const nextPatch = { street: name };
                if (!city && item?.city) {
                  nextPatch.city = item.city;
                }
                if (!province && item?.province) {
                  nextPatch.province = item.province;
                }
                update(nextPatch);
              }}
            />

            <div className="salo-ph-field">
              <label className="salo-ph-label" htmlFor="salo-ph-house-number">
                House / Building No.{requireHouseNumber ? <span className="salo-ph-required">*</span> : ' (Optional)'}
              </label>
              <input
                id="salo-ph-house-number"
                name={`salo_house_number_${fieldUid}`}
                type="text"
                autoComplete="off"
                maxLength={50}
                className={`salo-ph-input ${errors.houseNumber || errors.house_number ? 'is-error' : ''}`}
                value={houseNumber}
                placeholder="e.g. 123, Unit 4B, Sunrise Bldg."
                disabled={disabled}
                onFocus={(e) => scrollFieldIntoView(e.currentTarget)}
                onChange={(e) => update({ houseNumber: e.target.value })}
              />
              {(errors.houseNumber || errors.house_number) && (
                <span className="salo-ph-error">{errors.houseNumber || errors.house_number}</span>
              )}
            </div>

            <div className="salo-ph-field">
              <label className="salo-ph-label" htmlFor="salo-ph-postal">
                Postal Code (Optional)
              </label>
              <input
                id="salo-ph-postal"
                name={`salo_postal_${fieldUid}`}
                type="text"
                autoComplete="off"
                inputMode="numeric"
                maxLength={4}
                className={`salo-ph-input ${errors.postalCode ? 'is-error' : ''}`}
                value={value.postalCode || ''}
                placeholder="4-digit ZIP (e.g. 9000)"
                disabled={disabled}
                onFocus={(e) => scrollFieldIntoView(e.currentTarget)}
                onChange={(e) => update({ postalCode: e.target.value.replace(/\D/g, '').slice(0, 4) })}
              />
              {errors.postalCode && <span className="salo-ph-error">{errors.postalCode}</span>}
            </div>

            <div className="salo-ph-field salo-ph-field--full">
              <label className="salo-ph-label" htmlFor="salo-ph-details">
                Landmark (Optional)
              </label>
              <input
                id="salo-ph-details"
                name={`salo_landmark_${fieldUid}`}
                type="text"
                autoComplete="off"
                className="salo-ph-input"
                value={value.notes ?? value.landmark ?? ''}
                placeholder="e.g. near red gate / church"
                disabled={disabled}
                onFocus={(e) => scrollFieldIntoView(e.currentTarget)}
                onChange={(e) => update({ notes: e.target.value, landmark: e.target.value })}
              />
            </div>
          </>
        )}
      </div>
    </div>
  );
}
