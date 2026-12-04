# SALO Demo Seed Data & Google Drive Asset Plan

> **Important:** `database/seeds/` is for **local demo setup on `salo_db` only**. Never run demo seeds against a database with existing production/working user data. All seeds include a leftover-row guard that aborts if any user/transactional rows already exist.

---

## 1. How to Run (Backup First)

1. **Verify target database** in `backend/.env` (`DB_DATABASE=salo_db`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_USERNAME=root`).
2. **Verify Zamboanga City PSGC reference rows exist** in `provinces`, `cities`, and `barangays` (`city_id = 1` = `Zamboanga City`, `barangay_id IN (1, 3)`).
3. **Create a backup first** (kept outside git):
   ```powershell
   C:\xampp\mysql\bin\mysqldump.exe -h 127.0.0.1 -P 3306 -u root --triggers --routines --events --single-transaction salo_db --result-file=C:\xampp\salo-audit-backups\salo_db_before_seed.sql
   ```
4. **Load the 4 numbered seed files in order** with the client explicitly using `utf8mb4`:
   ```powershell
   Get-Content database\seeds\01_users_and_addresses.sql -Raw | C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root salo_db
   Get-Content database\seeds\02_restaurants_and_applications.sql -Raw | C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root salo_db
   Get-Content database\seeds\03_riders_and_applications.sql -Raw | C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root salo_db
   Get-Content database\seeds\04_menus_and_addons.sql -Raw | C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -h 127.0.0.1 -P 3306 -u root salo_db
   ```
5. **Create the admin account interactively** (receives `user_id = 13`, avoiding any ID collision with demo users `1..12`):
   ```powershell
   cd backend
   php artisan salo:bootstrap-admin
   ```
6. **Later, after uploading images to Google Drive**, fill in the `gdrive:{fileId}` values in `database/seeds/90_link_images_template.sql` and run it against `salo_db` with `--default-character-set=utf8mb4`.

All seed SQL files set the connection to `utf8mb4`; keep the explicit MySQL client charset option on imports so Unicode literals are decoded correctly.

### Verified encoding repair (2026-12-04)

After taking `C:\xampp\salo-audit-backups\salo_db_before_step3_fixes_2026-12-04.sql`, only values whose `HEX()` matched the verified double-encoded bytes were repaired:

- `restaurants`: `restaurant_name` and `registered_name` for ID 3; `reservation_notes` for ID 5.
- `restaurant_categories`: `category_name` for ID 4.
- `orders`: `restaurant_name` for IDs 1–3.
- `notifications`: `body` for IDs 1–3.

No schema or relationships changed. If rollback is needed, restore only these fields from the cited backup; the orders and notification rows were preserved.

## 2. Demo Password & Login Behaviour

- **Demo-only password (all 12 accounts):** `12345678`
- Stored in SQL only as a Laravel bcrypt hash (`$2y$12$...`), never plaintext.
- **Login identifiers:** Both **username** and **email** work on `POST /api/auth/login` (in the `email` field).
- **No OTP / verification prompt:** All 12 accounts are seeded with `account_status = 'active'` and `email_verified_at = '2026-12-01 08:00:00'`. No `password_reset_tokens` or OTP emails are created.
- **PasswordPolicy note:** `12345678` works for **login** (which only checks `Hash::check()`), **but** `App\Support\PasswordPolicy` rejects `12345678` on registration, password reset, and password change because it lacks uppercase/lowercase/special characters and is listed in `PasswordPolicy::COMMON_PASSWORDS`.

---

## 3. Demo Accounts (12 Users)

| `user_id` | Role | Name | Username | Email | Phone | Notes |
| ---: | --- | --- | --- | --- | --- | --- |
| 1 | Owner | Mikylla Delos Reyes | `mikmik` | `mikylla.delosreyes@gmail.com` | `+639171000001` | Owns Nori House `[R-1]` |
| 2 | Owner | France Pedro | `france` | `france.pedro@gmail.com` | `+639171000002` | Owns Siam Street `[R-2]` |
| 3 | Owner | Vaughn Evangelista | `vonny` | `vaughn.evangelista@gmail.com` | `+639171000003` | Owns Daily Grind Café `[R-3]` |
| 4 | Owner | Riza May | `may` | `riza.may@gmail.com` | `+639171000004` | Owns Green Habit `[R-4]` |
| 5 | Owner | Mike Gabriel | `mike` | `mike.gabriel@gmail.com` | `+639171000005` | Owns The Coastal Pot `[R-5]` |
| 6 | Rider | Isaac Gallela | `isaac` | `isaac.gallela@gmail.com` | `+639171000006` | `motorcycle` (Honda Click 125i, `ZMB1234`), `breakfast,lunch` |
| 7 | Rider | John Ivler | `ivler` | `john.ivler@gmail.com` | `+639171000007` | `e_bike` (Nwow ERV-2, `800W`), `afternoon,dinner` |
| 8 | Customer | Cassidy Himodo | `cass` | `cassidy.himodo@gmail.com` | `+639171000008` | 2 Zamboanga City addresses (`Home` default, `School`) |
| 9 | Customer | Ivan James | `ivan` | `ivan.james@gmail.com` | `+639171000009` | 1 Zamboanga City address (`Home` default) |
| 10 | Customer | Joel Himodo | `jojojo` | `joel.himodo@gmail.com` | `+639171000010` | 1 Zamboanga City address (`Home` default) |
| 11 | Customer | Ivy Pinero | `ivy` | `ivy.pinero@gmail.com` | `+639171000011` | 1 Zamboanga City address (`Home` default) |
| 12 | Customer | Jierah Ajos | `jeijie` | `jierah.ajos@gmail.com` | `+639171000012` | 1 Zamboanga City address (`Home` default) |

---

## 4. Seeded Entities Overview

- **5 Restaurants (`restaurant_id` `1..5`, all `restaurant_status = 'active'`, `is_published = 1`, Zamboanga City addresses):**
  - `[R-1]` **Nori House** (`Japanese`) — Delivery, Pickup, Dine-in, Reservations (3 tables: 2/4/6 seats; ₱200 deposit + ₱25 service fee). Open daily 11:00–22:00.
  - `[R-2]` **Siam Street** (`Thai`) — Delivery, Pickup, Dine-in, Reservations (3 tables: 2/4/6 seats; no deposit). Mon–Sat 10:30–21:30, **closed Sunday**.
  - `[R-3]` **Daily Grind Café** (`Café & Coffee`) — Delivery, Pickup, Dine-in, no reservations. **Open 24/7**.
  - `[R-4]` **Green Habit** (`Healthy Food`) — Delivery, Pickup only (cloud kitchen). Mon–Sat 08:00–20:00, Sun 09:00–18:00.
  - `[R-5]` **The Coastal Pot** (`Seafood`) — Delivery, Dine-in, Reservations (3 tables: 4/6/8 seats; ₱300 deposit + ₱30 service fee), no pickup. Tue–Sun 11:00–23:00, **closed Monday**.
- **21 Menu Categories & 105 Menu Items** (5 items per category, student-budget PHP prices ₱75–₱349, all `approval_status = 'approved'` and `is_published = 1`).
- **30 Add-on Options** (`add_on_groups` / `add_on_options` are modeled per `menu_item_id`, so each restaurant has 2 add-on groups × 3 options = **6 add-ons per restaurant**).
- **Approved Applications (`restaurant_applications` `1..5`, `rider_applications` `1..2`):** `application_status = 'approved'`, `reviewed_by = NULL` (no admin row invented).
- **Reviews:** Skipped because `CustomerReviewService` requires an eligible `delivered`/`completed` order (`orders` are not seeded).

---

## 5. Google Drive Image Plan (115 Images)

> **Important:** Use only your own, royalty-free, or AI-generated images — **never** photos or logos of real restaurants.
> - **Accepted formats:** `jpg`, `jpeg`, `png`, `webp` (max 5 MB per file; keep files small, ideally < 300 KB).
> - **Recommended dimensions:**
>   - **Logo (`logo.png`):** `512 × 512` px (`1:1` square, transparent or clean background).
>   - **Cover Photo (`cover.jpg`):** `1200 × 675` px (`16:9` landscape).
>   - **Menu Item (`*.jpg`):** `800 × 800` px (`1:1` square) or `800 × 600` px (`4:3`).
> - Image columns start as `NULL` (the frontend `RestaurantImage` component renders a clean fallback placeholder when `NULL`).

| Restaurant `[R-id]` | Type | What the picture should show | Exact Drive folder path | Exact file name |
| --- | --- | --- | --- | --- |
| Nori House `[R-1]` | Logo | Minimalist Japanese nori & ramen bowl emblem on clean background | `SALO/Restaurants/Nori House [R-1]/Logo` | `logo.png` |
| Nori House `[R-1]` | Cover Photo | Steaming tonkotsu ramen and sushi spread on dark wood table | `SALO/Restaurants/Nori House [R-1]/Cover Photo` | `cover.jpg` |
| Siam Street `[R-2]` | Logo | Warm Thai street-food lantern / noodle emblem on clean background | `SALO/Restaurants/Siam Street [R-2]/Logo` | `logo.png` |
| Siam Street `[R-2]` | Cover Photo | Vibrant Thai Pad Thai, green curry, and mango sticky rice spread | `SALO/Restaurants/Siam Street [R-2]/Cover Photo` | `cover.jpg` |
| Daily Grind Café `[R-3]` | Logo | Modern coffee bean & cup emblem for 24/7 specialty café | `SALO/Restaurants/Daily Grind Café [R-3]/Logo` | `logo.png` |
| Daily Grind Café `[R-3]` | Cover Photo | Cozy 24/7 café counter with iced Spanish latte and flaky croissants | `SALO/Restaurants/Daily Grind Café [R-3]/Cover Photo` | `cover.jpg` |
| Green Habit `[R-4]` | Logo | Fresh green leaf & salad bowl emblem on white/cream background | `SALO/Restaurants/Green Habit [R-4]/Logo` | `logo.png` |
| Green Habit `[R-4]` | Cover Photo | Colorful overhead flat-lay of fresh salad bowls and smoothie bowls | `SALO/Restaurants/Green Habit [R-4]/Cover Photo` | `cover.jpg` |
| The Coastal Pot `[R-5]` | Logo | Coastal anchor / crab pot emblem in navy & coral tones | `SALO/Restaurants/The Coastal Pot [R-5]/Logo` | `logo.png` |
| The Coastal Pot `[R-5]` | Cover Photo | Steaming Cajun seafood boil platter with shrimp, crabs, and corn | `SALO/Restaurants/The Coastal Pot [R-5]/Cover Photo` | `cover.jpg` |
| Nori House `[R-1]` | Menu item (Ramen) | Plated Tonkotsu Ramen — Creamy pork bone broth with chashu, ajitama egg, and scallions | `SALO/Restaurants/Nori House [R-1]/Menu/Ramen` | `tonkotsu-ramen.jpg` |
| Nori House `[R-1]` | Menu item (Ramen) | Plated Shoyu Ramen — Savory soy-seasoned chicken broth with nori and bamboo shoots | `SALO/Restaurants/Nori House [R-1]/Menu/Ramen` | `shoyu-ramen.jpg` |
| Nori House `[R-1]` | Menu item (Ramen) | Plated Spicy Miso Ramen — Rich red miso broth with chili oil, ground pork, and sweet corn | `SALO/Restaurants/Nori House [R-1]/Menu/Ramen` | `spicy-miso-ramen.jpg` |
| Nori House `[R-1]` | Menu item (Ramen) | Plated Tantanmen Ramen — Nutty sesame-chili broth topped with minced pork and bok choy | `SALO/Restaurants/Nori House [R-1]/Menu/Ramen` | `tantanmen-ramen.jpg` |
| Nori House `[R-1]` | Menu item (Ramen) | Plated Shio Butter Corn Ramen — Light sea-salt broth with sweet corn kernels and melted butter | `SALO/Restaurants/Nori House [R-1]/Menu/Ramen` | `shio-butter-corn-ramen.jpg` |
| Nori House `[R-1]` | Menu item (Sushi) | Plated California Maki — 8-piece crabstick, ripe mango, cucumber, and tobiko roll | `SALO/Restaurants/Nori House [R-1]/Menu/Sushi` | `california-maki.jpg` |
| Nori House `[R-1]` | Menu item (Sushi) | Plated Spicy Tuna Roll — 8-piece fresh tuna tossed in sriracha mayo and sesame seeds | `SALO/Restaurants/Nori House [R-1]/Menu/Sushi` | `spicy-tuna-roll.jpg` |
| Nori House `[R-1]` | Menu item (Sushi) | Plated Salmon Nigiri — 4 pieces of hand-pressed sushi rice topped with fresh salmon | `SALO/Restaurants/Nori House [R-1]/Menu/Sushi` | `salmon-nigiri.jpg` |
| Nori House `[R-1]` | Menu item (Sushi) | Plated Tempura Crunch Roll — Crispy shrimp tempura maki drizzled with sweet unagi glaze | `SALO/Restaurants/Nori House [R-1]/Menu/Sushi` | `tempura-crunch-roll.jpg` |
| Nori House `[R-1]` | Menu item (Sushi) | Plated Tamago Maki — 8-piece sweet Japanese rolled omelette maki, great for snacks | `SALO/Restaurants/Nori House [R-1]/Menu/Sushi` | `tamago-maki.jpg` |
| Nori House `[R-1]` | Menu item (Donburi) | Plated Gyudon Beef Bowl — Thinly sliced beef simmered in sweet dashi-soy over rice | `SALO/Restaurants/Nori House [R-1]/Menu/Donburi` | `gyudon-beef-bowl.jpg` |
| Nori House `[R-1]` | Menu item (Donburi) | Plated Katsudon — Crispy pork tonkatsu simmered with egg and onions over rice | `SALO/Restaurants/Nori House [R-1]/Menu/Donburi` | `katsudon.jpg` |
| Nori House `[R-1]` | Menu item (Donburi) | Plated Oyakodon — Tender chicken and soft-set egg in savory-sweet dashi glaze | `SALO/Restaurants/Nori House [R-1]/Menu/Donburi` | `oyakodon.jpg` |
| Nori House `[R-1]` | Menu item (Donburi) | Plated Chicken Teriyaki Don — Char-grilled chicken glazed in house teriyaki over steamed rice | `SALO/Restaurants/Nori House [R-1]/Menu/Donburi` | `chicken-teriyaki-don.jpg` |
| Nori House `[R-1]` | Menu item (Donburi) | Plated Ebi Tendon — Three golden prawn tempuras over rice with tentsuyu drizzle | `SALO/Restaurants/Nori House [R-1]/Menu/Donburi` | `ebi-tendon.jpg` |
| Nori House `[R-1]` | Menu item (Bento Meals) | Plated Chicken Karaage Bento — Crispy Japanese fried chicken with rice, salad, and tamago | `SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals` | `chicken-karaage-bento.jpg` |
| Nori House `[R-1]` | Menu item (Bento Meals) | Plated Pork Tonkatsu Bento — Breaded pork cutlet with tonkatsu sauce, cabbage, and rice | `SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals` | `pork-tonkatsu-bento.jpg` |
| Nori House `[R-1]` | Menu item (Bento Meals) | Plated Beef Yakiniku Bento — Seared garlic-soy beef strips with sesame rice and gyoza | `SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals` | `beef-yakiniku-bento.jpg` |
| Nori House `[R-1]` | Menu item (Bento Meals) | Plated Salmon Teriyaki Bento — Pan-seared salmon fillet with teriyaki glaze and sides | `SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals` | `salmon-teriyaki-bento.jpg` |
| Nori House `[R-1]` | Menu item (Bento Meals) | Plated Crispy Tofu Bento — Golden agedashi-style tofu with vegetable tempura and rice | `SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals` | `crispy-tofu-bento.jpg` |
| Siam Street `[R-2]` | Menu item (Pad Thai) | Plated Classic Chicken Pad Thai — Rice noodles with tender chicken, egg, bean sprouts, and peanuts | `SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai` | `classic-chicken-pad-thai.jpg` |
| Siam Street `[R-2]` | Menu item (Pad Thai) | Plated Shrimp Pad Thai — Wok-seared tiger shrimp with tamarind rice noodles and lime | `SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai` | `shrimp-pad-thai.jpg` |
| Siam Street `[R-2]` | Menu item (Pad Thai) | Plated Crispy Tofu Pad Thai — Plant-forward Pad Thai with golden tofu puffs and crushed nuts | `SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai` | `crispy-tofu-pad-thai.jpg` |
| Siam Street `[R-2]` | Menu item (Pad Thai) | Plated Spicy Beef Pad Thai — Sliced beef strips tossed in chili-tamarind Pad Thai sauce | `SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai` | `spicy-beef-pad-thai.jpg` |
| Siam Street `[R-2]` | Menu item (Pad Thai) | Plated Seafood Overload Pad Thai — Loaded with shrimp, squid rings, and mussels for sharing | `SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai` | `seafood-overload-pad-thai.jpg` |
| Siam Street `[R-2]` | Menu item (Thai Curry) | Plated Green Curry Chicken — Aromatic Thai green chili coconut curry with eggplant and basil | `SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry` | `green-curry-chicken.jpg` |
| Siam Street `[R-2]` | Menu item (Thai Curry) | Plated Red Curry Pork — Rich red curry paste simmered with pork slices and bamboo shoots | `SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry` | `red-curry-pork.jpg` |
| Siam Street `[R-2]` | Menu item (Thai Curry) | Plated Panang Beef Curry — Thick, nutty Panang coconut curry with tender beef and kaffir lime | `SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry` | `panang-beef-curry.jpg` |
| Siam Street `[R-2]` | Menu item (Thai Curry) | Plated Yellow Curry Shrimp — Mild turmeric coconut curry with plump shrimp and baby potatoes | `SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry` | `yellow-curry-shrimp.jpg` |
| Siam Street `[R-2]` | Menu item (Thai Curry) | Plated Massaman Chicken Curry — Warm spiced coconut curry with roasted peanuts and potatoes | `SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry` | `massaman-chicken-curry.jpg` |
| Siam Street `[R-2]` | Menu item (Tom Yum) | Plated Tom Yum Goong — Classic hot-and-sour prawn soup with lemongrass and galangal | `SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum` | `tom-yum-goong.jpg` |
| Siam Street `[R-2]` | Menu item (Tom Yum) | Plated Tom Yum Gai — Zesty chicken tom yum soup with oyster mushrooms and cilantro | `SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum` | `tom-yum-gai.jpg` |
| Siam Street `[R-2]` | Menu item (Tom Yum) | Plated Creamy Tom Yum Seafood — Evaporated milk-enriched tom yum loaded with mixed seafood | `SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum` | `creamy-tom-yum-seafood.jpg` |
| Siam Street `[R-2]` | Menu item (Tom Yum) | Plated Tom Yum Noodle Bowl — Rice noodles swimming in tangy tom yum broth with fish balls | `SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum` | `tom-yum-noodle-bowl.jpg` |
| Siam Street `[R-2]` | Menu item (Tom Yum) | Plated Tom Yum Mushroom Clear — Light clear herbal tom yum packed with assorted mushrooms | `SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum` | `tom-yum-mushroom-clear.jpg` |
| Siam Street `[R-2]` | Menu item (Mango Sticky Rice) | Plated Classic Mango Sticky Rice — Sweet coconut sticky rice with fresh Zamboanga mango slices | `SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice` | `classic-mango-sticky-rice.jpg` |
| Siam Street `[R-2]` | Menu item (Mango Sticky Rice) | Plated Pandan Mango Sticky Rice — Fragrant pandan-infused sticky rice with ripe mango and sesame | `SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice` | `pandan-mango-sticky-rice.jpg` |
| Siam Street `[R-2]` | Menu item (Mango Sticky Rice) | Plated Black Rice Mango — Nutty purple-black sticky rice with sweet mango and coconut | `SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice` | `black-rice-mango.jpg` |
| Siam Street `[R-2]` | Menu item (Mango Sticky Rice) | Plated Ube Mango Sticky Rice — Creamy ube-swirl coconut cream over warm sticky rice and mango | `SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice` | `ube-mango-sticky-rice.jpg` |
| Siam Street `[R-2]` | Menu item (Mango Sticky Rice) | Plated Mango Sticky Rice Duo — Sharing portion of two sticky rice mounds with double mango | `SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice` | `mango-sticky-rice-duo.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Specialty Coffee) | Plated Spanish Latte — Double espresso over condensed milk and steamed or iced milk | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee` | `spanish-latte.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Specialty Coffee) | Plated Iced Americano — Bold double-shot house roast over filtered water and ice | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee` | `iced-americano.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Specialty Coffee) | Plated Salted Caramel Macchiato — Velvety milk layered with espresso and house sea-salt caramel | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee` | `salted-caramel-macchiato.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Specialty Coffee) | Plated Matcha Espresso Fusion — Ceremonial matcha latte topped with a shot of dark espresso | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee` | `matcha-espresso-fusion.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Specialty Coffee) | Plated Vanilla Cold Brew — 18-hour steeped cold brew finished with vanilla sweet cream | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee` | `vanilla-cold-brew.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Pastries) | Plated Butter Croissant — Flaky laminated French-style croissant baked golden daily | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries` | `butter-croissant.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Pastries) | Plated Pain au Chocolat — Crisp pastry filled with two batons of dark Belgian chocolate | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries` | `pain-au-chocolat.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Pastries) | Plated Cinnamon Brioche Roll — Soft swirl brioche glazed with cream cheese vanilla icing | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries` | `cinnamon-brioche-roll.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Pastries) | Plated Blueberry Muffin — Moist bakery muffin bursting with wild blueberries and streusel | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries` | `blueberry-muffin.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Pastries) | Plated Banana Walnut Loaf — Warm spiced banana bread slice studded with toasted walnuts | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries` | `banana-walnut-loaf.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Sandwiches) | Plated Grilled Cheese Sourdough — Three-cheese melt on crisp garlic-buttered sourdough | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches` | `grilled-cheese-sourdough.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Sandwiches) | Plated Chicken Pesto Panini — Grilled chicken breast, basil pesto, and mozzarella on ciabatta | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches` | `chicken-pesto-panini.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Sandwiches) | Plated Tuna Melt Sandwich — Creamy herb tuna salad with melted cheddar on toasted brioche | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches` | `tuna-melt-sandwich.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Sandwiches) | Plated Clubhouse Sandwich — Triple-decker toasted bread with chicken, egg, and bacon | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches` | `clubhouse-sandwich.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Sandwiches) | Plated Ham and Egg Croissant — Warm butter croissant stuffed with smoky ham and folded egg | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches` | `ham-and-egg-croissant.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Brunch) | Plated Avocado Toast — Smashed avocado, poached egg, and chili flakes on sourdough | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch` | `avocado-toast.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Brunch) | Plated Buttermilk Pancake Stack — Three fluffy pancakes with whipped butter and maple syrup | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch` | `buttermilk-pancake-stack.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Brunch) | Plated Classic Eggs Benedict — Poached eggs and ham on English muffin with hollandaise | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch` | `classic-eggs-benedict.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Brunch) | Plated Big Breakfast Plate — Two eggs, beef sausage, hashbrowns, and buttered toast | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch` | `big-breakfast-plate.jpg` |
| Daily Grind Café `[R-3]` | Menu item (Brunch) | Plated Belgian Waffle Berry — Crisp waffle topped with mixed berries and Chantilly cream | `SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch` | `belgian-waffle-berry.jpg` |
| Green Habit `[R-4]` | Menu item (Salad Bowls) | Plated Grilled Chicken Caesar — Romaine, herb chicken, parmesan crisps, and light Caesar | `SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls` | `grilled-chicken-caesar.jpg` |
| Green Habit `[R-4]` | Menu item (Salad Bowls) | Plated Mediterranean Quinoa Bowl — Tri-color quinoa, feta, olives, cucumber, and lemon-herb | `SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls` | `mediterranean-quinoa-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Salad Bowls) | Plated Asian Sesame Tuna Salad — Seared tuna, edamame, shredded cabbage, and sesame-ginger | `SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls` | `asian-sesame-tuna-salad.jpg` |
| Green Habit `[R-4]` | Menu item (Salad Bowls) | Plated Harvest Cobb Salad — Greens, boiled egg, grilled chicken, corn, and avocado | `SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls` | `harvest-cobb-salad.jpg` |
| Green Habit `[R-4]` | Menu item (Salad Bowls) | Plated Spicy Tofu Crunch Bowl — Baked chili-garlic tofu, kale, carrots, and peanut dressing | `SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls` | `spicy-tofu-crunch-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Smoothie Bowls) | Plated Acai Berry Bowl — Blended acai and banana topped with granola and chia seeds | `SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls` | `acai-berry-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Smoothie Bowls) | Plated Mango Dragonfruit Bowl — Tropical pitaya-mango base with toasted coconut and kiwi | `SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls` | `mango-dragonfruit-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Smoothie Bowls) | Plated Green Matcha Smoothie Bowl — Spinach, mango, and matcha blend with almonds and cacao nibs | `SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls` | `green-matcha-smoothie-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Smoothie Bowls) | Plated Peanut Butter Banana Bowl — Creamy PB-banana base with rolled oats and dark chocolate | `SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls` | `peanut-butter-banana-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Smoothie Bowls) | Plated Tropical Pineapple Bowl — Pineapple-coconut smoothie bowl with mango and pumpkin seeds | `SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls` | `tropical-pineapple-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Wraps) | Plated Chicken Avocado Wrap — Grilled chicken, fresh avocado, greens, and yogurt ranch | `SALO/Restaurants/Green Habit [R-4]/Menu/Wraps` | `chicken-avocado-wrap.jpg` |
| Green Habit `[R-4]` | Menu item (Wraps) | Plated Falafel Hummus Wrap — Crispy chickpea falafel, creamy hummus, and pickled veggies | `SALO/Restaurants/Green Habit [R-4]/Menu/Wraps` | `falafel-hummus-wrap.jpg` |
| Green Habit `[R-4]` | Menu item (Wraps) | Plated Spicy Tuna Salad Wrap — Flaked tuna, sriracha yogurt, cucumber, and crisp lettuce | `SALO/Restaurants/Green Habit [R-4]/Menu/Wraps` | `spicy-tuna-salad-wrap.jpg` |
| Green Habit `[R-4]` | Menu item (Wraps) | Plated Herb Turkey Club Wrap — Roasted turkey breast, tomato, greens, and honey mustard | `SALO/Restaurants/Green Habit [R-4]/Menu/Wraps` | `herb-turkey-club-wrap.jpg` |
| Green Habit `[R-4]` | Menu item (Wraps) | Plated Roasted Veggie Pesto Wrap — Zucchini, bell peppers, spinach, and basil pesto in wheat wrap | `SALO/Restaurants/Green Habit [R-4]/Menu/Wraps` | `roasted-veggie-pesto-wrap.jpg` |
| Green Habit `[R-4]` | Menu item (Healthy Meals) | Plated Herb Chicken Brown Rice — Lean grilled chicken breast with brown rice and steamed broccoli | `SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals` | `herb-chicken-brown-rice.jpg` |
| Green Habit `[R-4]` | Menu item (Healthy Meals) | Plated Garlic Butter Salmon Rice — Baked salmon with garlic-lemon herb rice and roasted carrots | `SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals` | `garlic-butter-salmon-rice.jpg` |
| Green Habit `[R-4]` | Menu item (Healthy Meals) | Plated Teriyaki Tofu Quinoa — Glazed baked tofu over quinoa with edamame and sesame greens | `SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals` | `teriyaki-tofu-quinoa.jpg` |
| Green Habit `[R-4]` | Menu item (Healthy Meals) | Plated Lean Beef Broccoli Bowl — Stir-fried lean beef strips with broccoli over cauliflower rice | `SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals` | `lean-beef-broccoli-bowl.jpg` |
| Green Habit `[R-4]` | Menu item (Healthy Meals) | Plated Lemon Pepper Tuna Steak — Seared tuna steak with sweet potato mash and green beans | `SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals` | `lemon-pepper-tuna-steak.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Seafood Boils) | Plated Cajun Mixed Seafood Boil — Shrimp, mussels, corn, and baby potatoes in spicy Cajun butter | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils` | `cajun-mixed-seafood-boil.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Seafood Boils) | Plated Garlic Butter Crab Boil — Sweet mud crab, corn on the cob, and sausages in garlic butter | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils` | `garlic-butter-crab-boil.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Seafood Boils) | Plated Zamboanga Alavar Boil — Coastal boil tossed in signature rich Zamboanga alavar sauce | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils` | `zamboanga-alavar-boil.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Seafood Boils) | Plated Lemon Herb Shrimp Boil — Zesty lemon-butter shrimp bag with sweet corn and potatoes | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils` | `lemon-herb-shrimp-boil.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Seafood Boils) | Plated Solo Coastal Boil Bag — Single-serve boil with shrimp, mussels, sausage, and corn | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils` | `solo-coastal-boil-bag.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Shrimp) | Plated Buttered Garlic Shrimp — Wok-tossed prawns in golden garlic butter and parsley | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp` | `buttered-garlic-shrimp.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Shrimp) | Plated Salted Egg Shrimp — Crispy shrimp coated in rich, savory salted duck egg sauce | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp` | `salted-egg-shrimp.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Shrimp) | Plated Crispy Tempura Shrimp — Lightly battered crispy shrimp served with sweet chili dip | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp` | `crispy-tempura-shrimp.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Shrimp) | Plated Chili Garlic Prawns — Spicy wok-seared prawns with caramelized garlic and scallions | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp` | `chili-garlic-prawns.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Shrimp) | Plated Grilled Skewered Shrimp — Char-grilled marinated shrimp skewers with calamansi-soy dip | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp` | `grilled-skewered-shrimp.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Crabs) | Plated Curacha in Alavar Sauce — Zamboanga classic spanner crab in creamy coconut-alavar sauce | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs` | `curacha-in-alavar-sauce.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Crabs) | Plated Chili Crab — Sweet and spicy tomato-chili glazed crab served with mantou | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs` | `chili-crab.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Crabs) | Plated Black Pepper Crab — Cracked crab stir-fried in aromatic cracked black pepper sauce | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs` | `black-pepper-crab.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Crabs) | Plated Ginataang Alimasag — Blue crabs simmered in coconut milk with squash and string beans | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs` | `ginataang-alimasag.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Crabs) | Plated Steamed Garlic Crabs — Freshly steamed crabs topped with crispy toasted garlic bits | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs` | `steamed-garlic-crabs.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Mussels) | Plated Baked Cheesy Tahong — Half-shell green mussels baked with garlic butter and cheddar | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels` | `baked-cheesy-tahong.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Mussels) | Plated Garlic Wine Steamed Mussels — Plump mussels steamed in white garlic broth with herbs | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels` | `garlic-wine-steamed-mussels.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Mussels) | Plated Spicy Coconut Mussels — Green mussels simmered in chili-ginger coconut cream | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels` | `spicy-coconut-mussels.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Mussels) | Plated Crispy Fried Mussels — Lightly breaded mussel bites with spiced vinegar dip | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels` | `crispy-fried-mussels.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Mussels) | Plated Sizzling Garlic Tahong — Hot plate of green mussels drenched in savory garlic gravy | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels` | `sizzling-garlic-tahong.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Fish Platters) | Plated Grilled Tuna Belly — Juicy char-grilled tuna belly marinated in calamansi-soy | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters` | `grilled-tuna-belly.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Fish Platters) | Plated Crispy Boneless Bangus — Golden fried marinated milkfish with atsara and soy-vinegar | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters` | `crispy-boneless-bangus.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Fish Platters) | Plated Sweet and Sour Lapu-Lapu — Crispy grouper fillet topped with tangy bell pepper glaze | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters` | `sweet-and-sour-lapu-lapu.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Fish Platters) | Plated Inihaw na Tilapia — Whole charcoal-grilled tilapia stuffed with tomato and onion | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters` | `inihaw-na-tilapia.jpg` |
| The Coastal Pot `[R-5]` | Menu item (Fish Platters) | Plated Sinuglaw Platter — Grilled pork belly and fresh tuna kinilaw coastal platter | `SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters` | `sinuglaw-platter.jpg` |

---

## 6. Application Documents File-Name Plan (7 Applications)

> No `application_documents` rows are seeded yet. `AdminApplicationService` handles approved applications with `0` attached documents cleanly (`document_count = 0`).
> - **Accepted formats:** `pdf`, `jpg`, `jpeg`, `png` (max 5 MB per file).

| Applicant | Application `[A-id]` | Exact Drive folder path | Required document (`document_code`) | Exact file name |
| --- | --- | --- | --- | --- |
| Mikylla Delos Reyes (Nori House) | `[A-1]` | `SALO/Applications/Restaurant Applications/Mikylla Delos Reyes - Nori House [A-1]` | `dti_certificate` | `dti-certificate.pdf` |
| Mikylla Delos Reyes (Nori House) | `[A-1]` | `SALO/Applications/Restaurant Applications/Mikylla Delos Reyes - Nori House [A-1]` | `mayors_permit` | `mayors-permit.pdf` |
| Mikylla Delos Reyes (Nori House) | `[A-1]` | `SALO/Applications/Restaurant Applications/Mikylla Delos Reyes - Nori House [A-1]` | `government_id` | `government-id.jpg` |
| Mikylla Delos Reyes (Nori House) | `[A-1]` | `SALO/Applications/Restaurant Applications/Mikylla Delos Reyes - Nori House [A-1]` | `bir_2303` | `bir-2303.pdf` |
| France Pedro (Siam Street) | `[A-2]` | `SALO/Applications/Restaurant Applications/France Pedro - Siam Street [A-2]` | `dti_certificate` | `dti-certificate.pdf` |
| France Pedro (Siam Street) | `[A-2]` | `SALO/Applications/Restaurant Applications/France Pedro - Siam Street [A-2]` | `mayors_permit` | `mayors-permit.pdf` |
| France Pedro (Siam Street) | `[A-2]` | `SALO/Applications/Restaurant Applications/France Pedro - Siam Street [A-2]` | `government_id` | `government-id.jpg` |
| France Pedro (Siam Street) | `[A-2]` | `SALO/Applications/Restaurant Applications/France Pedro - Siam Street [A-2]` | `bir_2303` | `bir-2303.pdf` |
| Vaughn Evangelista (Daily Grind Café) | `[A-3]` | `SALO/Applications/Restaurant Applications/Vaughn Evangelista - Daily Grind Café [A-3]` | `dti_certificate` | `dti-certificate.pdf` |
| Vaughn Evangelista (Daily Grind Café) | `[A-3]` | `SALO/Applications/Restaurant Applications/Vaughn Evangelista - Daily Grind Café [A-3]` | `mayors_permit` | `mayors-permit.pdf` |
| Vaughn Evangelista (Daily Grind Café) | `[A-3]` | `SALO/Applications/Restaurant Applications/Vaughn Evangelista - Daily Grind Café [A-3]` | `government_id` | `government-id.jpg` |
| Vaughn Evangelista (Daily Grind Café) | `[A-3]` | `SALO/Applications/Restaurant Applications/Vaughn Evangelista - Daily Grind Café [A-3]` | `bir_2303` | `bir-2303.pdf` |
| Riza May (Green Habit) | `[A-4]` | `SALO/Applications/Restaurant Applications/Riza May - Green Habit [A-4]` | `dti_certificate` | `dti-certificate.pdf` |
| Riza May (Green Habit) | `[A-4]` | `SALO/Applications/Restaurant Applications/Riza May - Green Habit [A-4]` | `mayors_permit` | `mayors-permit.pdf` |
| Riza May (Green Habit) | `[A-4]` | `SALO/Applications/Restaurant Applications/Riza May - Green Habit [A-4]` | `government_id` | `government-id.jpg` |
| Riza May (Green Habit) | `[A-4]` | `SALO/Applications/Restaurant Applications/Riza May - Green Habit [A-4]` | `bir_2303` | `bir-2303.pdf` |
| Mike Gabriel (The Coastal Pot) | `[A-5]` | `SALO/Applications/Restaurant Applications/Mike Gabriel - The Coastal Pot [A-5]` | `sec_certificate` | `sec-certificate.pdf` |
| Mike Gabriel (The Coastal Pot) | `[A-5]` | `SALO/Applications/Restaurant Applications/Mike Gabriel - The Coastal Pot [A-5]` | `mayors_permit` | `mayors-permit.pdf` |
| Mike Gabriel (The Coastal Pot) | `[A-5]` | `SALO/Applications/Restaurant Applications/Mike Gabriel - The Coastal Pot [A-5]` | `government_id` | `government-id.jpg` |
| Mike Gabriel (The Coastal Pot) | `[A-5]` | `SALO/Applications/Restaurant Applications/Mike Gabriel - The Coastal Pot [A-5]` | `bir_2303` | `bir-2303.pdf` |
| Isaac Gallela (Motorcycle Rider) | `[A-1]` | `SALO/Applications/Rider Applications/Isaac Gallela [A-1]` | `government_id_front` | `government-id-front.jpg` |
| Isaac Gallela (Motorcycle Rider) | `[A-1]` | `SALO/Applications/Rider Applications/Isaac Gallela [A-1]` | `government_id_back` | `government-id-back.jpg` |
| Isaac Gallela (Motorcycle Rider) | `[A-1]` | `SALO/Applications/Rider Applications/Isaac Gallela [A-1]` | `selfie` | `selfie.jpg` |
| Isaac Gallela (Motorcycle Rider) | `[A-1]` | `SALO/Applications/Rider Applications/Isaac Gallela [A-1]` | `driver_license` | `driver-license.jpg` |
| Isaac Gallela (Motorcycle Rider) | `[A-1]` | `SALO/Applications/Rider Applications/Isaac Gallela [A-1]` | `lto_or` | `lto-or.pdf` |
| Isaac Gallela (Motorcycle Rider) | `[A-1]` | `SALO/Applications/Rider Applications/Isaac Gallela [A-1]` | `lto_cr` | `lto-cr.pdf` |
| John Ivler (E-Bike Rider) | `[A-2]` | `SALO/Applications/Rider Applications/John Ivler [A-2]` | `government_id_front` | `government-id-front.jpg` |
| John Ivler (E-Bike Rider) | `[A-2]` | `SALO/Applications/Rider Applications/John Ivler [A-2]` | `government_id_back` | `government-id-back.jpg` |
| John Ivler (E-Bike Rider) | `[A-2]` | `SALO/Applications/Rider Applications/John Ivler [A-2]` | `selfie` | `selfie.jpg` |
| John Ivler (E-Bike Rider) | `[A-2]` | `SALO/Applications/Rider Applications/John Ivler [A-2]` | `ebike_photo` | `ebike-photo.jpg` |
