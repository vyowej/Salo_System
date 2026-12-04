-- ============================================================================
-- 04_menus_and_addons.sql
-- 21 menu categories, 105 menu items (5 per category, student-budget PHP),
-- and 30 add-on options (6 per restaurant across 2 add-on groups each).
-- All items are approved and published with photo_image = NULL.
-- ============================================================================
SET NAMES utf8mb4;

START TRANSACTION;

-- 21 Menu Categories (explicit IDs 1..21)
INSERT INTO menu_categories (
    menu_category_id, restaurant_id, category_name, description, sort_order,
    is_active, draft_state, is_published,
    published_category_name, published_description, published_sort_order, published_is_active
) VALUES
-- 1. Nori House (1..4)
(1,  1, 'Ramen',             'Rich slow-simmered broths with springy noodles.',         1, 1, 'clean', 1, 'Ramen',             'Rich slow-simmered broths with springy noodles.',         1, 1),
(2,  1, 'Sushi',             'Freshly rolled maki and nigiri platters.',                2, 1, 'clean', 1, 'Sushi',             'Freshly rolled maki and nigiri platters.',                2, 1),
(3,  1, 'Donburi',           'Warm Japanese rice bowls with savory toppings.',          3, 1, 'clean', 1, 'Donburi',           'Warm Japanese rice bowls with savory toppings.',          3, 1),
(4,  1, 'Bento Meals',       'Complete student-friendly bento boxes.',                  4, 1, 'clean', 1, 'Bento Meals',       'Complete student-friendly bento boxes.',                  4, 1),
-- 2. Siam Street (5..8)
(5,  2, 'Pad Thai',          'Wok-tossed rice noodles with tamarind and peanuts.',      1, 1, 'clean', 1, 'Pad Thai',          'Wok-tossed rice noodles with tamarind and peanuts.',      1, 1),
(6,  2, 'Thai Curry',        'Creamy coconut curries served with jasmine rice.',        2, 1, 'clean', 1, 'Thai Curry',        'Creamy coconut curries served with jasmine rice.',        2, 1),
(7,  2, 'Tom Yum',           'Hot and sour lemongrass broth bowls.',                    3, 1, 'clean', 1, 'Tom Yum',           'Hot and sour lemongrass broth bowls.',                    3, 1),
(8,  2, 'Mango Sticky Rice', 'Sweet glutinous rice with ripe mango and coconut cream.', 4, 1, 'clean', 1, 'Mango Sticky Rice', 'Sweet glutinous rice with ripe mango and coconut cream.', 4, 1),
-- 3. Daily Grind Café (9..12)
(9,  3, 'Specialty Coffee',  'Espresso, cold brew, and signature iced lattes.',         1, 1, 'clean', 1, 'Specialty Coffee',  'Espresso, cold brew, and signature iced lattes.',         1, 1),
(10, 3, 'Pastries',          'Freshly baked croissants, muffins, and sweet loaves.',    2, 1, 'clean', 1, 'Pastries',          'Freshly baked croissants, muffins, and sweet loaves.',    2, 1),
(11, 3, 'Sandwiches',        'Toasted sourdough melts and deli paninis.',               3, 1, 'clean', 1, 'Sandwiches',        'Toasted sourdough melts and deli paninis.',               3, 1),
(12, 3, 'Brunch',            'All-day breakfast plates, waffles, and eggs.',            4, 1, 'clean', 1, 'Brunch',            'All-day breakfast plates, waffles, and eggs.',            4, 1),
-- 4. Green Habit (13..16)
(13, 4, 'Salad Bowls',       'Crisp greens, grains, and house dressings.',              1, 1, 'clean', 1, 'Salad Bowls',       'Crisp greens, grains, and house dressings.',              1, 1),
(14, 4, 'Smoothie Bowls',    'Chilled fruit blends topped with granola and seeds.',     2, 1, 'clean', 1, 'Smoothie Bowls',    'Chilled fruit blends topped with granola and seeds.',     2, 1),
(15, 4, 'Wraps',             'Whole-wheat tortilla wraps packed with protein.',         3, 1, 'clean', 1, 'Wraps',             'Whole-wheat tortilla wraps packed with protein.',         3, 1),
(16, 4, 'Healthy Meals',     'Macro-balanced rice and roasted veggie plates.',          4, 1, 'clean', 1, 'Healthy Meals',     'Macro-balanced rice and roasted veggie plates.',          4, 1),
-- 5. The Coastal Pot (17..21)
(17, 5, 'Seafood Boils',     'Cajun and garlic-butter seafood bags for sharing.',       1, 1, 'clean', 1, 'Seafood Boils',     'Cajun and garlic-butter seafood bags for sharing.',       1, 1),
(18, 5, 'Shrimp',            'Crispy, grilled, and saucy shrimp plates.',               2, 1, 'clean', 1, 'Shrimp',            'Crispy, grilled, and saucy shrimp plates.',               2, 1),
(19, 5, 'Crabs',             'Fresh mud crabs cooked in rich coastal sauces.',          3, 1, 'clean', 1, 'Crabs',             'Fresh mud crabs cooked in rich coastal sauces.',          3, 1),
(20, 5, 'Mussels',           'Baked and steamed green mussels.',                        4, 1, 'clean', 1, 'Mussels',           'Baked and steamed green mussels.',                        4, 1),
(21, 5, 'Fish Platters',     'Char-grilled and crispy whole fish platters.',            5, 1, 'clean', 1, 'Fish Platters',     'Char-grilled and crispy whole fish platters.',            5, 1);

-- 105 Menu Items (5 per category; explicit IDs 1..105; photo_image NULL)
INSERT INTO menu_items (
    menu_item_id, restaurant_id, menu_category_id, item_name, description,
    photo_image, base_price, availability_status, approval_status, sort_order,
    draft_state, is_published,
    published_menu_category_id, published_item_name, published_description,
    published_photo_image, published_base_price, published_sort_order, published_at
) VALUES
-- Nori House: Ramen (1..5)
(1,  1, 1, 'Tonkotsu Ramen',            'Creamy pork bone broth with chashu, ajitama egg, and scallions.', NULL, 189.00, 'available', 'approved', 1, 'clean', 1, 1, 'Tonkotsu Ramen',            'Creamy pork bone broth with chashu, ajitama egg, and scallions.', NULL, 189.00, 1, '2026-12-01 09:00:00'),
(2,  1, 1, 'Shoyu Ramen',               'Savory soy-seasoned chicken broth with nori and bamboo shoots.', NULL, 165.00, 'available', 'approved', 2, 'clean', 1, 1, 'Shoyu Ramen',               'Savory soy-seasoned chicken broth with nori and bamboo shoots.', NULL, 165.00, 2, '2026-12-01 09:00:00'),
(3,  1, 1, 'Spicy Miso Ramen',          'Rich red miso broth with chili oil, ground pork, and sweet corn.',NULL, 195.00, 'available', 'approved', 3, 'clean', 1, 1, 'Spicy Miso Ramen',          'Rich red miso broth with chili oil, ground pork, and sweet corn.',NULL, 195.00, 3, '2026-12-01 09:00:00'),
(4,  1, 1, 'Tantanmen Ramen',           'Nutty sesame-chili broth topped with minced pork and bok choy.',  NULL, 199.00, 'available', 'approved', 4, 'clean', 1, 1, 'Tantanmen Ramen',           'Nutty sesame-chili broth topped with minced pork and bok choy.',  NULL, 199.00, 4, '2026-12-01 09:00:00'),
(5,  1, 1, 'Shio Butter Corn Ramen',    'Light sea-salt broth with sweet corn kernels and melted butter.', NULL, 159.00, 'available', 'approved', 5, 'clean', 1, 1, 'Shio Butter Corn Ramen',    'Light sea-salt broth with sweet corn kernels and melted butter.', NULL, 159.00, 5, '2026-12-01 09:00:00'),
-- Nori House: Sushi (6..10)
(6,  1, 2, 'California Maki',           '8-piece crabstick, ripe mango, cucumber, and tobiko roll.',     NULL, 145.00, 'available', 'approved', 1, 'clean', 1, 2, 'California Maki',           '8-piece crabstick, ripe mango, cucumber, and tobiko roll.',     NULL, 145.00, 1, '2026-12-01 09:00:00'),
(7,  1, 2, 'Spicy Tuna Roll',           '8-piece fresh tuna tossed in sriracha mayo and sesame seeds.',  NULL, 175.00, 'available', 'approved', 2, 'clean', 1, 2, 'Spicy Tuna Roll',           '8-piece fresh tuna tossed in sriracha mayo and sesame seeds.',  NULL, 175.00, 2, '2026-12-01 09:00:00'),
(8,  1, 2, 'Salmon Nigiri',             '4 pieces of hand-pressed sushi rice topped with fresh salmon.',  NULL, 185.00, 'available', 'approved', 3, 'clean', 1, 2, 'Salmon Nigiri',             '4 pieces of hand-pressed sushi rice topped with fresh salmon.',  NULL, 185.00, 3, '2026-12-01 09:00:00'),
(9,  1, 2, 'Tempura Crunch Roll',       'Crispy shrimp tempura maki drizzled with sweet unagi glaze.',   NULL, 169.00, 'available', 'approved', 4, 'clean', 1, 2, 'Tempura Crunch Roll',       'Crispy shrimp tempura maki drizzled with sweet unagi glaze.',   NULL, 169.00, 4, '2026-12-01 09:00:00'),
(10, 1, 2, 'Tamago Maki',               '8-piece sweet Japanese rolled omelette maki, great for snacks.', NULL, 115.00, 'available', 'approved', 5, 'clean', 1, 2, 'Tamago Maki',               '8-piece sweet Japanese rolled omelette maki, great for snacks.', NULL, 115.00, 5, '2026-12-01 09:00:00'),
-- Nori House: Donburi (11..15)
(11, 1, 3, 'Gyudon Beef Bowl',          'Thinly sliced beef simmered in sweet dashi-soy over rice.',     NULL, 179.00, 'available', 'approved', 1, 'clean', 1, 3, 'Gyudon Beef Bowl',          'Thinly sliced beef simmered in sweet dashi-soy over rice.',     NULL, 179.00, 1, '2026-12-01 09:00:00'),
(12, 1, 3, 'Katsudon',                  'Crispy pork tonkatsu simmered with egg and onions over rice.',   NULL, 169.00, 'available', 'approved', 2, 'clean', 1, 3, 'Katsudon',                  'Crispy pork tonkatsu simmered with egg and onions over rice.',   NULL, 169.00, 2, '2026-12-01 09:00:00'),
(13, 1, 3, 'Oyakodon',                  'Tender chicken and soft-set egg in savory-sweet dashi glaze.',  NULL, 149.00, 'available', 'approved', 3, 'clean', 1, 3, 'Oyakodon',                  'Tender chicken and soft-set egg in savory-sweet dashi glaze.',  NULL, 149.00, 3, '2026-12-01 09:00:00'),
(14, 1, 3, 'Chicken Teriyaki Don',      'Char-grilled chicken glazed in house teriyaki over steamed rice.',NULL,155.00, 'available', 'approved', 4, 'clean', 1, 3, 'Chicken Teriyaki Don',      'Char-grilled chicken glazed in house teriyaki over steamed rice.',NULL,155.00, 4, '2026-12-01 09:00:00'),
(15, 1, 3, 'Ebi Tendon',                'Three golden prawn tempuras over rice with tentsuyu drizzle.',  NULL, 189.00, 'available', 'approved', 5, 'clean', 1, 3, 'Ebi Tendon',                'Three golden prawn tempuras over rice with tentsuyu drizzle.',  NULL, 189.00, 5, '2026-12-01 09:00:00'),
-- Nori House: Bento Meals (16..20)
(16, 1, 4, 'Chicken Karaage Bento',     'Crispy Japanese fried chicken with rice, salad, and tamago.',   NULL, 185.00, 'available', 'approved', 1, 'clean', 1, 4, 'Chicken Karaage Bento',     'Crispy Japanese fried chicken with rice, salad, and tamago.',   NULL, 185.00, 1, '2026-12-01 09:00:00'),
(17, 1, 4, 'Pork Tonkatsu Bento',       'Breaded pork cutlet with tonkatsu sauce, cabbage, and rice.',   NULL, 195.00, 'available', 'approved', 2, 'clean', 1, 4, 'Pork Tonkatsu Bento',       'Breaded pork cutlet with tonkatsu sauce, cabbage, and rice.',   NULL, 195.00, 2, '2026-12-01 09:00:00'),
(18, 1, 4, 'Beef Yakiniku Bento',       'Seared garlic-soy beef strips with sesame rice and gyoza.',     NULL, 215.00, 'available', 'approved', 3, 'clean', 1, 4, 'Beef Yakiniku Bento',       'Seared garlic-soy beef strips with sesame rice and gyoza.',     NULL, 215.00, 3, '2026-12-01 09:00:00'),
(19, 1, 4, 'Salmon Teriyaki Bento',     'Pan-seared salmon fillet with teriyaki glaze and sides.',       NULL, 245.00, 'available', 'approved', 4, 'clean', 1, 4, 'Salmon Teriyaki Bento',     'Pan-seared salmon fillet with teriyaki glaze and sides.',       NULL, 245.00, 4, '2026-12-01 09:00:00'),
(20, 1, 4, 'Crispy Tofu Bento',         'Golden agedashi-style tofu with vegetable tempura and rice.',   NULL, 155.00, 'available', 'approved', 5, 'clean', 1, 4, 'Crispy Tofu Bento',         'Golden agedashi-style tofu with vegetable tempura and rice.',   NULL, 155.00, 5, '2026-12-01 09:00:00'),

-- Siam Street: Pad Thai (21..25)
(21, 2, 5, 'Classic Chicken Pad Thai',  'Rice noodles with tender chicken, egg, bean sprouts, and peanuts.', NULL, 145.00, 'available', 'approved', 1, 'clean', 1, 5, 'Classic Chicken Pad Thai',  'Rice noodles with tender chicken, egg, bean sprouts, and peanuts.', NULL, 145.00, 1, '2026-12-01 09:00:00'),
(22, 2, 5, 'Shrimp Pad Thai',           'Wok-seared tiger shrimp with tamarind rice noodles and lime.',    NULL, 179.00, 'available', 'approved', 2, 'clean', 1, 5, 'Shrimp Pad Thai',           'Wok-seared tiger shrimp with tamarind rice noodles and lime.',    NULL, 179.00, 2, '2026-12-01 09:00:00'),
(23, 2, 5, 'Crispy Tofu Pad Thai',      'Plant-forward Pad Thai with golden tofu puffs and crushed nuts.', NULL, 135.00, 'available', 'approved', 3, 'clean', 1, 5, 'Crispy Tofu Pad Thai',      'Plant-forward Pad Thai with golden tofu puffs and crushed nuts.', NULL, 135.00, 3, '2026-12-01 09:00:00'),
(24, 2, 5, 'Spicy Beef Pad Thai',       'Sliced beef strips tossed in chili-tamarind Pad Thai sauce.',     NULL, 185.00, 'available', 'approved', 4, 'clean', 1, 5, 'Spicy Beef Pad Thai',       'Sliced beef strips tossed in chili-tamarind Pad Thai sauce.',     NULL, 185.00, 4, '2026-12-01 09:00:00'),
(25, 2, 5, 'Seafood Overload Pad Thai', 'Loaded with shrimp, squid rings, and mussels for sharing.',       NULL, 219.00, 'available', 'approved', 5, 'clean', 1, 5, 'Seafood Overload Pad Thai', 'Loaded with shrimp, squid rings, and mussels for sharing.',       NULL, 219.00, 5, '2026-12-01 09:00:00'),
-- Siam Street: Thai Curry (26..30)
(26, 2, 6, 'Green Curry Chicken',       'Aromatic Thai green chili coconut curry with eggplant and basil.',NULL, 169.00, 'available', 'approved', 1, 'clean', 1, 6, 'Green Curry Chicken',       'Aromatic Thai green chili coconut curry with eggplant and basil.',NULL, 169.00, 1, '2026-12-01 09:00:00'),
(27, 2, 6, 'Red Curry Pork',            'Rich red curry paste simmered with pork slices and bamboo shoots.',NULL,175.00, 'available', 'approved', 2, 'clean', 1, 6, 'Red Curry Pork',            'Rich red curry paste simmered with pork slices and bamboo shoots.',NULL,175.00, 2, '2026-12-01 09:00:00'),
(28, 2, 6, 'Panang Beef Curry',         'Thick, nutty Panang coconut curry with tender beef and kaffir lime.',NULL,199.00,'available', 'approved', 3, 'clean', 1, 6, 'Panang Beef Curry',         'Thick, nutty Panang coconut curry with tender beef and kaffir lime.',NULL,199.00, 3, '2026-12-01 09:00:00'),
(29, 2, 6, 'Yellow Curry Shrimp',       'Mild turmeric coconut curry with plump shrimp and baby potatoes.',NULL,189.00,'available', 'approved', 4, 'clean', 1, 6, 'Yellow Curry Shrimp',       'Mild turmeric coconut curry with plump shrimp and baby potatoes.',NULL,189.00, 4, '2026-12-01 09:00:00'),
(30, 2, 6, 'Massaman Chicken Curry',    'Warm spiced coconut curry with roasted peanuts and potatoes.',    NULL, 175.00, 'available', 'approved', 5, 'clean', 1, 6, 'Massaman Chicken Curry',    'Warm spiced coconut curry with roasted peanuts and potatoes.',    NULL, 175.00, 5, '2026-12-01 09:00:00'),
-- Siam Street: Tom Yum (31..35)
(31, 2, 7, 'Tom Yum Goong',             'Classic hot-and-sour prawn soup with lemongrass and galangal.',   NULL, 185.00, 'available', 'approved', 1, 'clean', 1, 7, 'Tom Yum Goong',             'Classic hot-and-sour prawn soup with lemongrass and galangal.',   NULL, 185.00, 1, '2026-12-01 09:00:00'),
(32, 2, 7, 'Tom Yum Gai',               'Zesty chicken tom yum soup with oyster mushrooms and cilantro.',  NULL, 155.00, 'available', 'approved', 2, 'clean', 1, 7, 'Tom Yum Gai',               'Zesty chicken tom yum soup with oyster mushrooms and cilantro.',  NULL, 155.00, 2, '2026-12-01 09:00:00'),
(33, 2, 7, 'Creamy Tom Yum Seafood',    'Evaporated milk-enriched tom yum loaded with mixed seafood.',     NULL, 205.00, 'available', 'approved', 3, 'clean', 1, 7, 'Creamy Tom Yum Seafood',    'Evaporated milk-enriched tom yum loaded with mixed seafood.',     NULL, 205.00, 3, '2026-12-01 09:00:00'),
(34, 2, 7, 'Tom Yum Noodle Bowl',       'Rice noodles swimming in tangy tom yum broth with fish balls.',   NULL, 165.00, 'available', 'approved', 4, 'clean', 1, 7, 'Tom Yum Noodle Bowl',       'Rice noodles swimming in tangy tom yum broth with fish balls.',   NULL, 165.00, 4, '2026-12-01 09:00:00'),
(35, 2, 7, 'Tom Yum Mushroom Clear',    'Light clear herbal tom yum packed with assorted mushrooms.',      NULL, 139.00, 'available', 'approved', 5, 'clean', 1, 7, 'Tom Yum Mushroom Clear',    'Light clear herbal tom yum packed with assorted mushrooms.',      NULL, 139.00, 5, '2026-12-01 09:00:00'),
-- Siam Street: Mango Sticky Rice (36..40)
(36, 2, 8, 'Classic Mango Sticky Rice', 'Sweet coconut sticky rice with fresh Zamboanga mango slices.',    NULL, 115.00, 'available', 'approved', 1, 'clean', 1, 8, 'Classic Mango Sticky Rice', 'Sweet coconut sticky rice with fresh Zamboanga mango slices.',    NULL, 115.00, 1, '2026-12-01 09:00:00'),
(37, 2, 8, 'Pandan Mango Sticky Rice',  'Fragrant pandan-infused sticky rice with ripe mango and sesame.', NULL, 125.00, 'available', 'approved', 2, 'clean', 1, 8, 'Pandan Mango Sticky Rice',  'Fragrant pandan-infused sticky rice with ripe mango and sesame.', NULL, 125.00, 2, '2026-12-01 09:00:00'),
(38, 2, 8, 'Black Rice Mango',          'Nutty purple-black sticky rice with sweet mango and coconut.',    NULL, 129.00, 'available', 'approved', 3, 'clean', 1, 8, 'Black Rice Mango',          'Nutty purple-black sticky rice with sweet mango and coconut.',    NULL, 129.00, 3, '2026-12-01 09:00:00'),
(39, 2, 8, 'Ube Mango Sticky Rice',     'Creamy ube-swirl coconut cream over warm sticky rice and mango.', NULL, 135.00, 'available', 'approved', 4, 'clean', 1, 8, 'Ube Mango Sticky Rice',     'Creamy ube-swirl coconut cream over warm sticky rice and mango.', NULL, 135.00, 4, '2026-12-01 09:00:00'),
(40, 2, 8, 'Mango Sticky Rice Duo',     'Sharing portion of two sticky rice mounds with double mango.',    NULL, 195.00, 'available', 'approved', 5, 'clean', 1, 8, 'Mango Sticky Rice Duo',     'Sharing portion of two sticky rice mounds with double mango.',    NULL, 195.00, 5, '2026-12-01 09:00:00'),

-- Daily Grind Café: Specialty Coffee (41..45)
(41, 3, 9,  'Spanish Latte',            'Double espresso over condensed milk and steamed or iced milk.',   NULL, 115.00, 'available', 'approved', 1, 'clean', 1, 9,  'Spanish Latte',            'Double espresso over condensed milk and steamed or iced milk.',   NULL, 115.00, 1, '2026-12-01 09:00:00'),
(42, 3, 9,  'Iced Americano',           'Bold double-shot house roast over filtered water and ice.',       NULL, 95.00,  'available', 'approved', 2, 'clean', 1, 9,  'Iced Americano',           'Bold double-shot house roast over filtered water and ice.',       NULL, 95.00,  2, '2026-12-01 09:00:00'),
(43, 3, 9,  'Salted Caramel Macchiato', 'Velvety milk layered with espresso and house sea-salt caramel.',  NULL, 129.00, 'available', 'approved', 3, 'clean', 1, 9,  'Salted Caramel Macchiato', 'Velvety milk layered with espresso and house sea-salt caramel.',  NULL, 129.00, 3, '2026-12-01 09:00:00'),
(44, 3, 9,  'Matcha Espresso Fusion',   'Ceremonial matcha latte topped with a shot of dark espresso.',   NULL, 135.00, 'available', 'approved', 4, 'clean', 1, 9,  'Matcha Espresso Fusion',   'Ceremonial matcha latte topped with a shot of dark espresso.',   NULL, 135.00, 4, '2026-12-01 09:00:00'),
(45, 3, 9,  'Vanilla Cold Brew',        '18-hour steeped cold brew finished with vanilla sweet cream.',    NULL, 120.00, 'available', 'approved', 5, 'clean', 1, 9,  'Vanilla Cold Brew',        '18-hour steeped cold brew finished with vanilla sweet cream.',    NULL, 120.00, 5, '2026-12-01 09:00:00'),
-- Daily Grind Café: Pastries (46..50)
(46, 3, 10, 'Butter Croissant',         'Flaky laminated French-style croissant baked golden daily.',     NULL, 85.00,  'available', 'approved', 1, 'clean', 1, 10, 'Butter Croissant',         'Flaky laminated French-style croissant baked golden daily.',     NULL, 85.00,  1, '2026-12-01 09:00:00'),
(47, 3, 10, 'Pain au Chocolat',         'Crisp pastry filled with two batons of dark Belgian chocolate.',  NULL, 99.00,  'available', 'approved', 2, 'clean', 1, 10, 'Pain au Chocolat',         'Crisp pastry filled with two batons of dark Belgian chocolate.',  NULL, 99.00,  2, '2026-12-01 09:00:00'),
(48, 3, 10, 'Cinnamon Brioche Roll',    'Soft swirl brioche glazed with cream cheese vanilla icing.',     NULL, 95.00,  'available', 'approved', 3, 'clean', 1, 10, 'Cinnamon Brioche Roll',    'Soft swirl brioche glazed with cream cheese vanilla icing.',     NULL, 95.00,  3, '2026-12-01 09:00:00'),
(49, 3, 10, 'Blueberry Muffin',         'Moist bakery muffin bursting with wild blueberries and streusel.',NULL, 80.00,  'available', 'approved', 4, 'clean', 1, 10, 'Blueberry Muffin',         'Moist bakery muffin bursting with wild blueberries and streusel.',NULL, 80.00,  4, '2026-12-01 09:00:00'),
(50, 3, 10, 'Banana Walnut Loaf',       'Warm spiced banana bread slice studded with toasted walnuts.',   NULL, 75.00,  'available', 'approved', 5, 'clean', 1, 10, 'Banana Walnut Loaf',       'Warm spiced banana bread slice studded with toasted walnuts.',   NULL, 75.00,  5, '2026-12-01 09:00:00'),
-- Daily Grind Café: Sandwiches (51..55)
(51, 3, 11, 'Grilled Cheese Sourdough', 'Three-cheese melt on crisp garlic-buttered sourdough.',          NULL, 135.00, 'available', 'approved', 1, 'clean', 1, 11, 'Grilled Cheese Sourdough', 'Three-cheese melt on crisp garlic-buttered sourdough.',          NULL, 135.00, 1, '2026-12-01 09:00:00'),
(52, 3, 11, 'Chicken Pesto Panini',     'Grilled chicken breast, basil pesto, and mozzarella on ciabatta.',NULL, 159.00, 'available', 'approved', 2, 'clean', 1, 11, 'Chicken Pesto Panini',     'Grilled chicken breast, basil pesto, and mozzarella on ciabatta.',NULL, 159.00, 2, '2026-12-01 09:00:00'),
(53, 3, 11, 'Tuna Melt Sandwich',       'Creamy herb tuna salad with melted cheddar on toasted brioche.', NULL, 145.00, 'available', 'approved', 3, 'clean', 1, 11, 'Tuna Melt Sandwich',       'Creamy herb tuna salad with melted cheddar on toasted brioche.', NULL, 145.00, 3, '2026-12-01 09:00:00'),
(54, 3, 11, 'Clubhouse Sandwich',       'Triple-decker toasted bread with chicken, egg, and bacon.',     NULL, 169.00, 'available', 'approved', 4, 'clean', 1, 11, 'Clubhouse Sandwich',       'Triple-decker toasted bread with chicken, egg, and bacon.',     NULL, 169.00, 4, '2026-12-01 09:00:00'),
(55, 3, 11, 'Ham and Egg Croissant',    'Warm butter croissant stuffed with smoky ham and folded egg.',  NULL, 139.00, 'available', 'approved', 5, 'clean', 1, 11, 'Ham and Egg Croissant',    'Warm butter croissant stuffed with smoky ham and folded egg.',  NULL, 139.00, 5, '2026-12-01 09:00:00'),
-- Daily Grind Café: Brunch (56..60)
(56, 3, 12, 'Avocado Toast',            'Smashed avocado, poached egg, and chili flakes on sourdough.',    NULL, 149.00, 'available', 'approved', 1, 'clean', 1, 12, 'Avocado Toast',            'Smashed avocado, poached egg, and chili flakes on sourdough.',    NULL, 149.00, 1, '2026-12-01 09:00:00'),
(57, 3, 12, 'Buttermilk Pancake Stack', 'Three fluffy pancakes with whipped butter and maple syrup.',    NULL, 135.00, 'available', 'approved', 2, 'clean', 1, 12, 'Buttermilk Pancake Stack', 'Three fluffy pancakes with whipped butter and maple syrup.',    NULL, 135.00, 2, '2026-12-01 09:00:00'),
(58, 3, 12, 'Classic Eggs Benedict',    'Poached eggs and ham on English muffin with hollandaise.',      NULL, 179.00, 'available', 'approved', 3, 'clean', 1, 12, 'Classic Eggs Benedict',    'Poached eggs and ham on English muffin with hollandaise.',      NULL, 179.00, 3, '2026-12-01 09:00:00'),
(59, 3, 12, 'Big Breakfast Plate',      'Two eggs, beef sausage, hashbrowns, and buttered toast.',       NULL, 199.00, 'available', 'approved', 4, 'clean', 1, 12, 'Big Breakfast Plate',      'Two eggs, beef sausage, hashbrowns, and buttered toast.',       NULL, 199.00, 4, '2026-12-01 09:00:00'),
(60, 3, 12, 'Belgian Waffle Berry',     'Crisp waffle topped with mixed berries and Chantilly cream.',   NULL, 155.00, 'available', 'approved', 5, 'clean', 1, 12, 'Belgian Waffle Berry',     'Crisp waffle topped with mixed berries and Chantilly cream.',   NULL, 155.00, 5, '2026-12-01 09:00:00'),

-- Green Habit: Salad Bowls (61..65)
(61, 4, 13, 'Grilled Chicken Caesar',   'Romaine, herb chicken, parmesan crisps, and light Caesar.',     NULL, 165.00, 'available', 'approved', 1, 'clean', 1, 13, 'Grilled Chicken Caesar',   'Romaine, herb chicken, parmesan crisps, and light Caesar.',     NULL, 165.00, 1, '2026-12-01 09:00:00'),
(62, 4, 13, 'Mediterranean Quinoa Bowl','Tri-color quinoa, feta, olives, cucumber, and lemon-herb.',     NULL, 175.00, 'available', 'approved', 2, 'clean', 1, 13, 'Mediterranean Quinoa Bowl','Tri-color quinoa, feta, olives, cucumber, and lemon-herb.',     NULL, 175.00, 2, '2026-12-01 09:00:00'),
(63, 4, 13, 'Asian Sesame Tuna Salad',  'Seared tuna, edamame, shredded cabbage, and sesame-ginger.',    NULL, 189.00, 'available', 'approved', 3, 'clean', 1, 13, 'Asian Sesame Tuna Salad',  'Seared tuna, edamame, shredded cabbage, and sesame-ginger.',    NULL, 189.00, 3, '2026-12-01 09:00:00'),
(64, 4, 13, 'Harvest Cobb Salad',       'Greens, boiled egg, grilled chicken, corn, and avocado.',       NULL, 179.00, 'available', 'approved', 4, 'clean', 1, 13, 'Harvest Cobb Salad',       'Greens, boiled egg, grilled chicken, corn, and avocado.',       NULL, 179.00, 4, '2026-12-01 09:00:00'),
(65, 4, 13, 'Spicy Tofu Crunch Bowl',   'Baked chili-garlic tofu, kale, carrots, and peanut dressing.',  NULL, 149.00, 'available', 'approved', 5, 'clean', 1, 13, 'Spicy Tofu Crunch Bowl',   'Baked chili-garlic tofu, kale, carrots, and peanut dressing.',  NULL, 149.00, 5, '2026-12-01 09:00:00'),
-- Green Habit: Smoothie Bowls (66..70)
(66, 4, 14, 'Acai Berry Bowl',          'Blended acai and banana topped with granola and chia seeds.',   NULL, 155.00, 'available', 'approved', 1, 'clean', 1, 14, 'Acai Berry Bowl',          'Blended acai and banana topped with granola and chia seeds.',   NULL, 155.00, 1, '2026-12-01 09:00:00'),
(67, 4, 14, 'Mango Dragonfruit Bowl',   'Tropical pitaya-mango base with toasted coconut and kiwi.',     NULL, 149.00, 'available', 'approved', 2, 'clean', 1, 14, 'Mango Dragonfruit Bowl',   'Tropical pitaya-mango base with toasted coconut and kiwi.',     NULL, 149.00, 2, '2026-12-01 09:00:00'),
(68, 4, 14, 'Green Matcha Smoothie Bowl','Spinach, mango, and matcha blend with almonds and cacao nibs.',NULL, 159.00, 'available', 'approved', 3, 'clean', 1, 14, 'Green Matcha Smoothie Bowl','Spinach, mango, and matcha blend with almonds and cacao nibs.',NULL, 159.00, 3, '2026-12-01 09:00:00'),
(69, 4, 14, 'Peanut Butter Banana Bowl','Creamy PB-banana base with rolled oats and dark chocolate.',    NULL, 145.00, 'available', 'approved', 4, 'clean', 1, 14, 'Peanut Butter Banana Bowl','Creamy PB-banana base with rolled oats and dark chocolate.',    NULL, 145.00, 4, '2026-12-01 09:00:00'),
(70, 4, 14, 'Tropical Pineapple Bowl',  'Pineapple-coconut smoothie bowl with mango and pumpkin seeds.', NULL, 145.00, 'available', 'approved', 5, 'clean', 1, 14, 'Tropical Pineapple Bowl',  'Pineapple-coconut smoothie bowl with mango and pumpkin seeds.', NULL, 145.00, 5, '2026-12-01 09:00:00'),
-- Green Habit: Wraps (71..75)
(71, 4, 15, 'Chicken Avocado Wrap',     'Grilled chicken, fresh avocado, greens, and yogurt ranch.',     NULL, 155.00, 'available', 'approved', 1, 'clean', 1, 15, 'Chicken Avocado Wrap',     'Grilled chicken, fresh avocado, greens, and yogurt ranch.',     NULL, 155.00, 1, '2026-12-01 09:00:00'),
(72, 4, 15, 'Falafel Hummus Wrap',      'Crispy chickpea falafel, creamy hummus, and pickled veggies.',  NULL, 145.00, 'available', 'approved', 2, 'clean', 1, 15, 'Falafel Hummus Wrap',      'Crispy chickpea falafel, creamy hummus, and pickled veggies.',  NULL, 145.00, 2, '2026-12-01 09:00:00'),
(73, 4, 15, 'Spicy Tuna Salad Wrap',    'Flaked tuna, sriracha yogurt, cucumber, and crisp lettuce.',   NULL, 159.00, 'available', 'approved', 3, 'clean', 1, 15, 'Spicy Tuna Salad Wrap',    'Flaked tuna, sriracha yogurt, cucumber, and crisp lettuce.',   NULL, 159.00, 3, '2026-12-01 09:00:00'),
(74, 4, 15, 'Herb Turkey Club Wrap',    'Roasted turkey breast, tomato, greens, and honey mustard.',     NULL, 165.00, 'available', 'approved', 4, 'clean', 1, 15, 'Herb Turkey Club Wrap',    'Roasted turkey breast, tomato, greens, and honey mustard.',     NULL, 165.00, 4, '2026-12-01 09:00:00'),
(75, 4, 15, 'Roasted Veggie Pesto Wrap','Zucchini, bell peppers, spinach, and basil pesto in wheat wrap.',NULL,139.00,'available', 'approved', 5, 'clean', 1, 15, 'Roasted Veggie Pesto Wrap','Zucchini, bell peppers, spinach, and basil pesto in wheat wrap.',NULL,139.00, 5, '2026-12-01 09:00:00'),
-- Green Habit: Healthy Meals (76..80)
(76, 4, 16, 'Herb Chicken Brown Rice',  'Lean grilled chicken breast with brown rice and steamed broccoli.',NULL,169.00,'available','approved', 1, 'clean', 1, 16, 'Herb Chicken Brown Rice',  'Lean grilled chicken breast with brown rice and steamed broccoli.',NULL,169.00, 1, '2026-12-01 09:00:00'),
(77, 4, 16, 'Garlic Butter Salmon Rice','Baked salmon with garlic-lemon herb rice and roasted carrots.', NULL, 229.00, 'available', 'approved', 2, 'clean', 1, 16, 'Garlic Butter Salmon Rice','Baked salmon with garlic-lemon herb rice and roasted carrots.', NULL, 229.00, 2, '2026-12-01 09:00:00'),
(78, 4, 16, 'Teriyaki Tofu Quinoa',     'Glazed baked tofu over quinoa with edamame and sesame greens.', NULL, 155.00, 'available', 'approved', 3, 'clean', 1, 16, 'Teriyaki Tofu Quinoa',     'Glazed baked tofu over quinoa with edamame and sesame greens.', NULL, 155.00, 3, '2026-12-01 09:00:00'),
(79, 4, 16, 'Lean Beef Broccoli Bowl',  'Stir-fried lean beef strips with broccoli over cauliflower rice.',NULL,195.00,'available','approved', 4, 'clean', 1, 16, 'Lean Beef Broccoli Bowl',  'Stir-fried lean beef strips with broccoli over cauliflower rice.',NULL,195.00, 4, '2026-12-01 09:00:00'),
(80, 4, 16, 'Lemon Pepper Tuna Steak',  'Seared tuna steak with sweet potato mash and green beans.',     NULL, 199.00, 'available', 'approved', 5, 'clean', 1, 16, 'Lemon Pepper Tuna Steak',  'Seared tuna steak with sweet potato mash and green beans.',     NULL, 199.00, 5, '2026-12-01 09:00:00'),

-- The Coastal Pot: Seafood Boils (81..85)
(81, 5, 17, 'Cajun Mixed Seafood Boil', 'Shrimp, mussels, corn, and baby potatoes in spicy Cajun butter.',NULL, 329.00, 'available', 'approved', 1, 'clean', 1, 17, 'Cajun Mixed Seafood Boil', 'Shrimp, mussels, corn, and baby potatoes in spicy Cajun butter.',NULL, 329.00, 1, '2026-12-01 09:00:00'),
(82, 5, 17, 'Garlic Butter Crab Boil',  'Sweet mud crab, corn on the cob, and sausages in garlic butter.',NULL, 349.00, 'available', 'approved', 2, 'clean', 1, 17, 'Garlic Butter Crab Boil',  'Sweet mud crab, corn on the cob, and sausages in garlic butter.',NULL, 349.00, 2, '2026-12-01 09:00:00'),
(83, 5, 17, 'Zamboanga Alavar Boil',    'Coastal boil tossed in signature rich Zamboanga alavar sauce.', NULL, 339.00, 'available', 'approved', 3, 'clean', 1, 17, 'Zamboanga Alavar Boil',    'Coastal boil tossed in signature rich Zamboanga alavar sauce.', NULL, 339.00, 3, '2026-12-01 09:00:00'),
(84, 5, 17, 'Lemon Herb Shrimp Boil',   'Zesty lemon-butter shrimp bag with sweet corn and potatoes.',   NULL, 289.00, 'available', 'approved', 4, 'clean', 1, 17, 'Lemon Herb Shrimp Boil',   'Zesty lemon-butter shrimp bag with sweet corn and potatoes.',   NULL, 289.00, 4, '2026-12-01 09:00:00'),
(85, 5, 17, 'Solo Coastal Boil Bag',    'Single-serve boil with shrimp, mussels, sausage, and corn.',    NULL, 229.00, 'available', 'approved', 5, 'clean', 1, 17, 'Solo Coastal Boil Bag',    'Single-serve boil with shrimp, mussels, sausage, and corn.',    NULL, 229.00, 5, '2026-12-01 09:00:00'),
-- The Coastal Pot: Shrimp (86..90)
(86, 5, 18, 'Buttered Garlic Shrimp',   'Wok-tossed prawns in golden garlic butter and parsley.',        NULL, 219.00, 'available', 'approved', 1, 'clean', 1, 18, 'Buttered Garlic Shrimp',   'Wok-tossed prawns in golden garlic butter and parsley.',        NULL, 219.00, 1, '2026-12-01 09:00:00'),
(87, 5, 18, 'Salted Egg Shrimp',        'Crispy shrimp coated in rich, savory salted duck egg sauce.',   NULL, 239.00, 'available', 'approved', 2, 'clean', 1, 18, 'Salted Egg Shrimp',        'Crispy shrimp coated in rich, savory salted duck egg sauce.',   NULL, 239.00, 2, '2026-12-01 09:00:00'),
(88, 5, 18, 'Crispy Tempura Shrimp',    'Lightly battered crispy shrimp served with sweet chili dip.',   NULL, 199.00, 'available', 'approved', 3, 'clean', 1, 18, 'Crispy Tempura Shrimp',    'Lightly battered crispy shrimp served with sweet chili dip.',   NULL, 199.00, 3, '2026-12-01 09:00:00'),
(89, 5, 18, 'Chili Garlic Prawns',      'Spicy wok-seared prawns with caramelized garlic and scallions.',NULL, 229.00, 'available', 'approved', 4, 'clean', 1, 18, 'Chili Garlic Prawns',      'Spicy wok-seared prawns with caramelized garlic and scallions.',NULL, 229.00, 4, '2026-12-01 09:00:00'),
(90, 5, 18, 'Grilled Skewered Shrimp',  'Char-grilled marinated shrimp skewers with calamansi-soy dip.', NULL, 189.00, 'available', 'approved', 5, 'clean', 1, 18, 'Grilled Skewered Shrimp',  'Char-grilled marinated shrimp skewers with calamansi-soy dip.', NULL, 189.00, 5, '2026-12-01 09:00:00'),
-- The Coastal Pot: Crabs (91..95)
(91, 5, 19, 'Curacha in Alavar Sauce',  'Zamboanga classic spanner crab in creamy coconut-alavar sauce.',NULL, 349.00, 'available', 'approved', 1, 'clean', 1, 19, 'Curacha in Alavar Sauce',  'Zamboanga classic spanner crab in creamy coconut-alavar sauce.',NULL, 349.00, 1, '2026-12-01 09:00:00'),
(92, 5, 19, 'Chili Crab',               'Sweet and spicy tomato-chili glazed crab served with mantou.',  NULL, 329.00, 'available', 'approved', 2, 'clean', 1, 19, 'Chili Crab',               'Sweet and spicy tomato-chili glazed crab served with mantou.',  NULL, 329.00, 2, '2026-12-01 09:00:00'),
(93, 5, 19, 'Black Pepper Crab',        'Cracked crab stir-fried in aromatic cracked black pepper sauce.',NULL,329.00, 'available', 'approved', 3, 'clean', 1, 19, 'Black Pepper Crab',        'Cracked crab stir-fried in aromatic cracked black pepper sauce.',NULL,329.00, 3, '2026-12-01 09:00:00'),
(94, 5, 19, 'Ginataang Alimasag',       'Blue crabs simmered in coconut milk with squash and string beans.',NULL,279.00,'available','approved', 4, 'clean', 1, 19, 'Ginataang Alimasag',       'Blue crabs simmered in coconut milk with squash and string beans.',NULL,279.00, 4, '2026-12-01 09:00:00'),
(95, 5, 19, 'Steamed Garlic Crabs',     'Freshly steamed crabs topped with crispy toasted garlic bits.', NULL, 299.00, 'available', 'approved', 5, 'clean', 1, 19, 'Steamed Garlic Crabs',     'Freshly steamed crabs topped with crispy toasted garlic bits.', NULL, 299.00, 5, '2026-12-01 09:00:00'),
-- The Coastal Pot: Mussels (96..100)
(96, 5, 20, 'Baked Cheesy Tahong',      'Half-shell green mussels baked with garlic butter and cheddar.',NULL, 169.00, 'available', 'approved', 1, 'clean', 1, 20, 'Baked Cheesy Tahong',      'Half-shell green mussels baked with garlic butter and cheddar.',NULL, 169.00, 1, '2026-12-01 09:00:00'),
(97, 5, 20, 'Garlic Wine Steamed Mussels','Plump mussels steamed in white garlic broth with herbs.',     NULL, 179.00, 'available', 'approved', 2, 'clean', 1, 20, 'Garlic Wine Steamed Mussels','Plump mussels steamed in white garlic broth with herbs.',     NULL, 179.00, 2, '2026-12-01 09:00:00'),
(98, 5, 20, 'Spicy Coconut Mussels',    'Green mussels simmered in chili-ginger coconut cream.',       NULL, 175.00, 'available', 'approved', 3, 'clean', 1, 20, 'Spicy Coconut Mussels',    'Green mussels simmered in chili-ginger coconut cream.',       NULL, 175.00, 3, '2026-12-01 09:00:00'),
(99, 5, 20, 'Crispy Fried Mussels',     'Lightly breaded mussel bites with spiced vinegar dip.',       NULL, 149.00, 'available', 'approved', 4, 'clean', 1, 20, 'Crispy Fried Mussels',     'Lightly breaded mussel bites with spiced vinegar dip.',       NULL, 149.00, 4, '2026-12-01 09:00:00'),
(100,5, 20, 'Sizzling Garlic Tahong',   'Hot plate of green mussels drenched in savory garlic gravy.',   NULL, 185.00, 'available', 'approved', 5, 'clean', 1, 20, 'Sizzling Garlic Tahong',   'Hot plate of green mussels drenched in savory garlic gravy.',   NULL, 185.00, 5, '2026-12-01 09:00:00'),
-- The Coastal Pot: Fish Platters (101..105)
(101,5, 21, 'Grilled Tuna Belly',       'Juicy char-grilled tuna belly marinated in calamansi-soy.',   NULL, 249.00, 'available', 'approved', 1, 'clean', 1, 21, 'Grilled Tuna Belly',       'Juicy char-grilled tuna belly marinated in calamansi-soy.',   NULL, 249.00, 1, '2026-12-01 09:00:00'),
(102,5, 21, 'Crispy Boneless Bangus',   'Golden fried marinated milkfish with atsara and soy-vinegar.',NULL, 189.00, 'available', 'approved', 2, 'clean', 1, 21, 'Crispy Boneless Bangus',   'Golden fried marinated milkfish with atsara and soy-vinegar.',NULL, 189.00, 2, '2026-12-01 09:00:00'),
(103,5, 21, 'Sweet and Sour Lapu-Lapu', 'Crispy grouper fillet topped with tangy bell pepper glaze.',   NULL, 289.00, 'available', 'approved', 3, 'clean', 1, 21, 'Sweet and Sour Lapu-Lapu', 'Crispy grouper fillet topped with tangy bell pepper glaze.',   NULL, 289.00, 3, '2026-12-01 09:00:00'),
(104,5, 21, 'Inihaw na Tilapia',        'Whole charcoal-grilled tilapia stuffed with tomato and onion.', NULL, 179.00, 'available', 'approved', 4, 'clean', 1, 21, 'Inihaw na Tilapia',        'Whole charcoal-grilled tilapia stuffed with tomato and onion.', NULL, 179.00, 4, '2026-12-01 09:00:00'),
(105,5, 21, 'Sinuglaw Platter',         'Grilled pork belly and fresh tuna kinilaw coastal platter.',  NULL, 269.00, 'available', 'approved', 5, 'clean', 1, 21, 'Sinuglaw Platter',         'Grilled pork belly and fresh tuna kinilaw coastal platter.',  NULL, 269.00, 5, '2026-12-01 09:00:00');

-- 10 Add-on Groups (2 per restaurant, attached to signature menu items; 3 options each = 6 add-ons per restaurant)
INSERT INTO add_on_groups (
    add_on_group_id, menu_item_id, group_name, is_required, minimum_selections, maximum_selections, sort_order
) VALUES
-- Nori House (items 1 & 11)
(1,  1,  'Ramen Toppings',     0, 0, 3, 1),
(2,  11, 'Donburi Extras',     0, 0, 3, 1),
-- Siam Street (items 21 & 26)
(3,  21, 'Pad Thai Extras',    0, 0, 3, 1),
(4,  26, 'Curry Sides',        0, 0, 3, 1),
-- Daily Grind Café (items 41 & 51)
(5,  41, 'Coffee Upgrades',    0, 0, 3, 1),
(6,  51, 'Sandwich Add-Ons',   0, 0, 3, 1),
-- Green Habit (items 61 & 66)
(7,  61, 'Salad Boosters',     0, 0, 3, 1),
(8,  66, 'Smoothie Toppings',  0, 0, 3, 1),
-- The Coastal Pot (items 81 & 101)
(9,  81, 'Boil Extras',        0, 0, 3, 1),
(10, 101,'Platter Sides',      0, 0, 3, 1);

-- 30 Add-on Options (6 per restaurant)
INSERT INTO add_on_options (
    add_on_option_id, add_on_group_id, option_name, additional_price, is_available, sort_order
) VALUES
-- Nori House (6)
(1,  1, 'Extra Ajitama Egg',    30.00, 1, 1),
(2,  1, 'Extra Chashu Pork',    55.00, 1, 2),
(3,  1, 'Extra Ramen Noodles',  40.00, 1, 3),
(4,  2, 'Steamed Japanese Rice',35.00, 1, 1),
(5,  2, 'Onsen Egg',            25.00, 1, 2),
(6,  2, 'Nori Sheets (3 pcs)',  20.00, 1, 3),
-- Siam Street (6)
(7,  3, 'Extra Crushed Peanuts',15.00, 1, 1),
(8,  3, 'Extra Shrimp (3 pcs)', 55.00, 1, 2),
(9,  3, 'Fried Egg',            25.00, 1, 3),
(10, 4, 'Steamed Jasmine Rice', 35.00, 1, 1),
(11, 4, 'Thai Crispy Roti',     45.00, 1, 2),
(12, 4, 'Extra Thai Chili Oil', 15.00, 1, 3),
-- Daily Grind Café (6)
(13, 5, 'Extra Espresso Shot',  35.00, 1, 1),
(14, 5, 'Oat Milk Upgrade',     30.00, 1, 2),
(15, 5, 'Vanilla Syrup Pump',   20.00, 1, 3),
(16, 6, 'Extra Melted Cheddar', 30.00, 1, 1),
(17, 6, 'Crispy Bacon Strip',   45.00, 1, 2),
(18, 6, 'Side Potato Chips',    35.00, 1, 3),
-- Green Habit (6)
(19, 7, 'Extra Grilled Chicken',60.00, 1, 1),
(20, 7, 'Sliced Avocado',       45.00, 1, 2),
(21, 7, 'Boiled Egg',           25.00, 1, 3),
(22, 8, 'Extra Honey Granola',  30.00, 1, 1),
(23, 8, 'Chia Seeds',           20.00, 1, 2),
(24, 8, 'Peanut Butter Drizzle',25.00, 1, 3),
-- The Coastal Pot (6)
(25, 9, 'Sweet Corn Cob (2 pcs)',35.00, 1, 1),
(26, 9, 'Garlic Rice Platter',  45.00, 1, 2),
(27, 9, 'Extra Cajun Butter',   30.00, 1, 3),
(28,10, 'Steamed White Rice',   25.00, 1, 1),
(29,10, 'Atchara Pickled Papaya',25.00, 1, 2),
(30,10, 'Chili Calamansi Dip',  15.00, 1, 3);

COMMIT;
