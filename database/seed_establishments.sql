-- MEMOLOG Optional Non-Destructive Sample Establishments & Catalog Seed
-- Safe to run multiple times (idempotent via external_place_id).
-- Clearly distinguishes merchant_catalog, rider_reported, rider_manual, and unverified entries.

BEGIN;

INSERT INTO establishments (name, category, address, locality, latitude, longitude, contact_no, info_source, external_place_id, notes)
VALUES
('Jollibee - Quezon Ave', 'Fast Food', 'Quezon Ave cor. Scout Albano, Quezon City', 'Quezon City', 14.636800, 121.031500, '(02) 8898-7777', 'rider_reported', 'seed:jollibee-qave', 'Drive-thru & takeout counter open 24 hours'),
('Jollibee - Espana Blvd', 'Fast Food', 'Espana Blvd near Lacson Ave, Sampaloc, Manila', 'Manila', 14.611900, 120.990100, '(02) 8898-7777', 'rider_reported', 'seed:jollibee-espana', 'Takeout pickup counter inside'),
('McDonald''s - Morayta', 'Fast Food', 'Nicanor Reyes St (Morayta), Sampaloc, Manila', 'Manila', 14.603800, 120.988200, '(02) 8862-3600', 'rider_reported', 'seed:mcdo-morayta', 'Open 24 hours, rider pickup lane'),
('McDonald''s - Timog Ave', 'Fast Food', 'Timog Ave cor. Tomas Morato, Quezon City', 'Quezon City', 14.634500, 121.036100, '(02) 8862-3600', 'rider_reported', 'seed:mcdo-timog', 'Quick takeout counter'),
('Aling Nena''s Pandesal Bakery', 'Bakery', '42 Mabini St, Brgy. Mariana, Quezon City', 'Quezon City', 14.618200, 121.028900, '0917-410-2201', 'merchant_catalog', 'seed:aling-nena-bakery', 'Fresh hot pandesal baked 5:00 AM - 7:00 PM'),
('San Roque Panaderia', 'Bakery', '18 Dapitan St, Sampaloc, Manila', 'Manila', 14.614300, 120.992400, NULL, 'rider_manual', 'seed:san-roque-bakery', 'Local neighborhood bakery, cash only'),
('7-Eleven - Taft Ave', 'Convenience Store', '760 Taft Ave, Malate, Manila', 'Manila', 14.576400, 120.988600, NULL, 'rider_reported', 'seed:711-taft', 'Open 24/7'),
('Puregold Jr. - Espana', 'Grocery Store', 'Espana Blvd cor. Blumentritt, Manila', 'Manila', 14.615200, 120.995600, NULL, 'rider_reported', 'seed:puregold-espana', 'Full grocery aisle, open 7:00 AM - 9:00 PM'),
('Kamuning Public Market', 'Public Market', 'Judge Jimenez St, Kamuning, Quezon City', 'Quezon City', 14.629500, 121.041900, NULL, 'rider_manual', 'seed:kamuning-market', 'Fresh meat, fish, vegetables, and local food stalls'),
('Kuya Jun''s Sari-Sari Store', 'Local Stall', 'Corner 5th St & Mabini St, Quezon City', 'Quezon City', 14.621400, 121.030800, NULL, 'rider_manual', 'seed:kuya-jun-sarisari', 'Drinks, ice, snacks, and basic household items'),
('Mercury Drug - Quezon Ave', 'Pharmacy', 'Quezon Ave near Delta, Quezon City', 'Quezon City', 14.637100, 121.033200, '(02) 8911-5071', 'rider_reported', 'seed:mercury-qave', '24-hour branch')
ON CONFLICT (external_place_id) DO NOTHING;

-- Sample catalog entries (idempotent via NOT EXISTS)
INSERT INTO establishment_products (establishment_id, product_name, category, description, unit_label, reference_price, info_source, availability_status)
SELECT e.establishment_id, v.product_name, v.category, v.description, v.unit_label, v.reference_price, v.info_source, v.availability_status
FROM establishments e
JOIN (VALUES
    ('seed:aling-nena-bakery', 'Regular Pandesal', 'Bakery', 'Freshly baked soft pandesal', 'pc', 3.00, 'merchant_catalog', 'confirmed_available'),
    ('seed:aling-nena-bakery', 'Malunggay Cheese Pandesal', 'Bakery', 'Baked morning and afternoon batches', 'pc', 5.00, 'merchant_catalog', 'confirmed_available'),
    ('seed:aling-nena-bakery', 'Spanish Bread', 'Bakery', 'Sweet buttery roll', 'pc', 8.00, 'merchant_catalog', 'confirmed_available'),
    ('seed:aling-nena-bakery', 'Monay Loaf', 'Bakery', 'Classic bakery bread', 'pc', 12.00, 'rider_reported', 'reported_available'),
    ('seed:san-roque-bakery', 'Hot Pandesal', 'Bakery', 'Local morning pandesal', 'pc', 2.50, 'rider_reported', 'unverified'),
    ('seed:jollibee-qave', 'Yumburger Solo', 'Fast Food', 'Classic Jollibee beef burger', 'pc', 45.00, 'rider_reported', 'reported_available'),
    ('seed:jollibee-qave', 'Cheesy Yumburger', 'Fast Food', 'Yumburger with cheese', 'pc', 69.00, 'rider_reported', 'reported_available'),
    ('seed:jollibee-qave', '1-pc Chickenjoy Solo', 'Fast Food', 'Original or Spicy with rice', 'order', 92.00, 'rider_reported', 'reported_available'),
    ('seed:jollibee-espana', 'Yumburger Solo', 'Fast Food', 'Classic Jollibee beef burger', 'pc', 45.00, 'rider_reported', 'unverified'),
    ('seed:mcdo-morayta', 'Burger McDo Solo', 'Fast Food', 'Classic beef burger', 'pc', 48.00, 'rider_reported', 'reported_available'),
    ('seed:mcdo-morayta', 'McCrispy Chicken Sandwich', 'Fast Food', 'Crispy chicken burger', 'pc', 65.00, 'rider_reported', 'unverified'),
    ('seed:mcdo-timog', 'Cheeseburger Solo', 'Fast Food', 'Beef burger with cheese', 'pc', 79.00, 'rider_reported', 'unverified'),
    ('seed:711-taft', 'Bottled Mineral Water 500ml', 'Beverages', 'Chilled drinking water', 'bottle', 18.00, 'rider_reported', 'reported_available'),
    ('seed:711-taft', 'Coke Mismo 295ml', 'Beverages', 'Chilled softdrink', 'bottle', 24.00, 'rider_reported', 'unverified'),
    ('seed:puregold-espana', 'Fresh Eggs (Medium)', 'Grocery', '1 tray (30 pcs) or half tray', 'tray', 215.00, 'rider_reported', 'unverified'),
    ('seed:puregold-espana', 'Bottled Water 1L', 'Beverages', 'Purified drinking water', 'bottle', 26.00, 'rider_reported', 'reported_available'),
    ('seed:kuya-jun-sarisari', 'Bottled Water 500ml', 'Beverages', 'Cold bottled water', 'bottle', 15.00, 'rider_reported', 'unverified'),
    ('seed:mercury-qave', 'Paracetamol 500mg (10s)', 'Pharmacy', 'Over-the-counter fever & pain relief', 'pack', 45.00, 'rider_reported', 'unverified')
) AS v(ext_id, product_name, category, description, unit_label, reference_price, info_source, availability_status)
ON e.external_place_id = v.ext_id
WHERE NOT EXISTS (
    SELECT 1 FROM establishment_products ep
    WHERE ep.establishment_id = e.establishment_id AND LOWER(ep.product_name) = LOWER(v.product_name)
);

COMMIT;
