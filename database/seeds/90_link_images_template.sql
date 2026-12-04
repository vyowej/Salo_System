-- ============================================================================
-- 90_link_images_template.sql
-- Template to link uploaded Google Drive images (5 logos + 5 covers + 105 menu photos).
-- Replace each gdrive:PASTE_FILE_ID_HERE with the real Drive fileId after upload.
-- ============================================================================
SET NAMES utf8mb4;

START TRANSACTION;

-- ----------------------------------------------------------------------------
-- Nori House [R-1]
-- ----------------------------------------------------------------------------
-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Logo
-- File Name:    logo.png
UPDATE restaurants SET logo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 1;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Cover Photo
-- File Name:    cover.jpg
UPDATE restaurants SET cover_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 1;

-- ----------------------------------------------------------------------------
-- Siam Street [R-2]
-- ----------------------------------------------------------------------------
-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Logo
-- File Name:    logo.png
UPDATE restaurants SET logo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 2;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Cover Photo
-- File Name:    cover.jpg
UPDATE restaurants SET cover_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 2;

-- ----------------------------------------------------------------------------
-- Daily Grind Café [R-3]
-- ----------------------------------------------------------------------------
-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Logo
-- File Name:    logo.png
UPDATE restaurants SET logo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 3;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Cover Photo
-- File Name:    cover.jpg
UPDATE restaurants SET cover_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 3;

-- ----------------------------------------------------------------------------
-- Green Habit [R-4]
-- ----------------------------------------------------------------------------
-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Logo
-- File Name:    logo.png
UPDATE restaurants SET logo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 4;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Cover Photo
-- File Name:    cover.jpg
UPDATE restaurants SET cover_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 4;

-- ----------------------------------------------------------------------------
-- The Coastal Pot [R-5]
-- ----------------------------------------------------------------------------
-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Logo
-- File Name:    logo.png
UPDATE restaurants SET logo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 5;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Cover Photo
-- File Name:    cover.jpg
UPDATE restaurants SET cover_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE restaurant_id = 5;

-- ----------------------------------------------------------------------------
-- Menu Item Photos (105 items)
-- ----------------------------------------------------------------------------

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Ramen
-- File Name:    tonkotsu-ramen.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 1;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Ramen
-- File Name:    shoyu-ramen.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 2;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Ramen
-- File Name:    spicy-miso-ramen.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 3;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Ramen
-- File Name:    tantanmen-ramen.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 4;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Ramen
-- File Name:    shio-butter-corn-ramen.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 5;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Sushi
-- File Name:    california-maki.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 6;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Sushi
-- File Name:    spicy-tuna-roll.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 7;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Sushi
-- File Name:    salmon-nigiri.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 8;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Sushi
-- File Name:    tempura-crunch-roll.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 9;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Sushi
-- File Name:    tamago-maki.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 10;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Donburi
-- File Name:    gyudon-beef-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 11;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Donburi
-- File Name:    katsudon.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 12;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Donburi
-- File Name:    oyakodon.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 13;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Donburi
-- File Name:    chicken-teriyaki-don.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 14;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Donburi
-- File Name:    ebi-tendon.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 15;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals
-- File Name:    chicken-karaage-bento.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 16;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals
-- File Name:    pork-tonkatsu-bento.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 17;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals
-- File Name:    beef-yakiniku-bento.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 18;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals
-- File Name:    salmon-teriyaki-bento.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 19;

-- Drive Folder: SALO/Restaurants/Nori House [R-1]/Menu/Bento Meals
-- File Name:    crispy-tofu-bento.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 20;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai
-- File Name:    classic-chicken-pad-thai.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 21;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai
-- File Name:    shrimp-pad-thai.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 22;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai
-- File Name:    crispy-tofu-pad-thai.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 23;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai
-- File Name:    spicy-beef-pad-thai.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 24;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Pad Thai
-- File Name:    seafood-overload-pad-thai.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 25;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry
-- File Name:    green-curry-chicken.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 26;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry
-- File Name:    red-curry-pork.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 27;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry
-- File Name:    panang-beef-curry.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 28;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry
-- File Name:    yellow-curry-shrimp.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 29;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Thai Curry
-- File Name:    massaman-chicken-curry.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 30;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum
-- File Name:    tom-yum-goong.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 31;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum
-- File Name:    tom-yum-gai.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 32;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum
-- File Name:    creamy-tom-yum-seafood.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 33;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum
-- File Name:    tom-yum-noodle-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 34;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Tom Yum
-- File Name:    tom-yum-mushroom-clear.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 35;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice
-- File Name:    classic-mango-sticky-rice.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 36;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice
-- File Name:    pandan-mango-sticky-rice.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 37;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice
-- File Name:    black-rice-mango.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 38;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice
-- File Name:    ube-mango-sticky-rice.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 39;

-- Drive Folder: SALO/Restaurants/Siam Street [R-2]/Menu/Mango Sticky Rice
-- File Name:    mango-sticky-rice-duo.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 40;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee
-- File Name:    spanish-latte.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 41;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee
-- File Name:    iced-americano.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 42;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee
-- File Name:    salted-caramel-macchiato.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 43;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee
-- File Name:    matcha-espresso-fusion.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 44;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Specialty Coffee
-- File Name:    vanilla-cold-brew.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 45;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries
-- File Name:    butter-croissant.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 46;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries
-- File Name:    pain-au-chocolat.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 47;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries
-- File Name:    cinnamon-brioche-roll.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 48;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries
-- File Name:    blueberry-muffin.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 49;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Pastries
-- File Name:    banana-walnut-loaf.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 50;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches
-- File Name:    grilled-cheese-sourdough.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 51;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches
-- File Name:    chicken-pesto-panini.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 52;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches
-- File Name:    tuna-melt-sandwich.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 53;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches
-- File Name:    clubhouse-sandwich.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 54;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Sandwiches
-- File Name:    ham-and-egg-croissant.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 55;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch
-- File Name:    avocado-toast.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 56;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch
-- File Name:    buttermilk-pancake-stack.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 57;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch
-- File Name:    classic-eggs-benedict.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 58;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch
-- File Name:    big-breakfast-plate.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 59;

-- Drive Folder: SALO/Restaurants/Daily Grind Café [R-3]/Menu/Brunch
-- File Name:    belgian-waffle-berry.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 60;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls
-- File Name:    grilled-chicken-caesar.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 61;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls
-- File Name:    mediterranean-quinoa-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 62;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls
-- File Name:    asian-sesame-tuna-salad.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 63;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls
-- File Name:    harvest-cobb-salad.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 64;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Salad Bowls
-- File Name:    spicy-tofu-crunch-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 65;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls
-- File Name:    acai-berry-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 66;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls
-- File Name:    mango-dragonfruit-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 67;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls
-- File Name:    green-matcha-smoothie-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 68;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls
-- File Name:    peanut-butter-banana-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 69;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Smoothie Bowls
-- File Name:    tropical-pineapple-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 70;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Wraps
-- File Name:    chicken-avocado-wrap.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 71;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Wraps
-- File Name:    falafel-hummus-wrap.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 72;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Wraps
-- File Name:    spicy-tuna-salad-wrap.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 73;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Wraps
-- File Name:    herb-turkey-club-wrap.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 74;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Wraps
-- File Name:    roasted-veggie-pesto-wrap.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 75;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals
-- File Name:    herb-chicken-brown-rice.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 76;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals
-- File Name:    garlic-butter-salmon-rice.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 77;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals
-- File Name:    teriyaki-tofu-quinoa.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 78;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals
-- File Name:    lean-beef-broccoli-bowl.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 79;

-- Drive Folder: SALO/Restaurants/Green Habit [R-4]/Menu/Healthy Meals
-- File Name:    lemon-pepper-tuna-steak.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 80;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils
-- File Name:    cajun-mixed-seafood-boil.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 81;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils
-- File Name:    garlic-butter-crab-boil.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 82;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils
-- File Name:    zamboanga-alavar-boil.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 83;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils
-- File Name:    lemon-herb-shrimp-boil.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 84;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Seafood Boils
-- File Name:    solo-coastal-boil-bag.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 85;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp
-- File Name:    buttered-garlic-shrimp.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 86;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp
-- File Name:    salted-egg-shrimp.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 87;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp
-- File Name:    crispy-tempura-shrimp.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 88;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp
-- File Name:    chili-garlic-prawns.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 89;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Shrimp
-- File Name:    grilled-skewered-shrimp.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 90;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs
-- File Name:    curacha-in-alavar-sauce.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 91;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs
-- File Name:    chili-crab.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 92;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs
-- File Name:    black-pepper-crab.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 93;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs
-- File Name:    ginataang-alimasag.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 94;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Crabs
-- File Name:    steamed-garlic-crabs.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 95;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels
-- File Name:    baked-cheesy-tahong.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 96;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels
-- File Name:    garlic-wine-steamed-mussels.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 97;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels
-- File Name:    spicy-coconut-mussels.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 98;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels
-- File Name:    crispy-fried-mussels.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 99;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Mussels
-- File Name:    sizzling-garlic-tahong.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 100;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters
-- File Name:    grilled-tuna-belly.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 101;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters
-- File Name:    crispy-boneless-bangus.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 102;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters
-- File Name:    sweet-and-sour-lapu-lapu.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 103;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters
-- File Name:    inihaw-na-tilapia.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 104;

-- Drive Folder: SALO/Restaurants/The Coastal Pot [R-5]/Menu/Fish Platters
-- File Name:    sinuglaw-platter.jpg
UPDATE menu_items SET photo_image = 'gdrive:PASTE_FILE_ID_HERE', published_photo_image = 'gdrive:PASTE_FILE_ID_HERE' WHERE menu_item_id = 105;

COMMIT;
