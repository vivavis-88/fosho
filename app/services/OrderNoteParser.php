<?php

declare(strict_types=1);

/**
 * Deterministic, local natural-language order note organizer (English & Filipino/Taglish).
 * Never invents missing quantities, products, prices, or instructions.
 * Produces editable suggestions that the rider reviews before or after saving.
 */
class OrderNoteParser
{
    private const WORD_NUMBERS = [
        'a' => 1, 'an' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4,
        'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
        'eleven' => 11, 'twelve' => 12, 'dozen' => 12, 'half dozen' => 6, 'fifteen' => 15, 'twenty' => 20,
        'isa' => 1, 'isang' => 1, 'dalawa' => 2, 'dalawang' => 2, 'tatlo' => 3, 'tatlong' => 3,
        'apat' => 4, 'apat na' => 4, 'lima' => 5, 'limang' => 5, 'anim' => 6, 'anim na' => 6,
        'pito' => 7, 'pitong' => 7, 'walo' => 8, 'walong' => 8, 'siyam' => 9, 'siyam na' => 9,
        'sampu' => 10, 'sampung' => 10,
    ];

    private const UNITS = [
        'pcs', 'pc', 'pieces', 'piece', 'piraso',
        'pack', 'packs', 'pakete', 'balot',
        'bottle', 'bottles', 'bottled', 'bote',
        'box', 'boxes', 'kahon',
        'bag', 'bags', 'supot',
        'can', 'cans', 'lata',
        'tray', 'trays',
        'loaf', 'loaves',
        'kg', 'kilo', 'kilos', 'kilogram', 'kilograms', 'g', 'grams', 'gram',
        'l', 'liter', 'liters', 'litre', 'litres', 'ml',
        'sachet', 'sachets', 'cup', 'cups', 'order', 'orders', 'serving', 'servings',
        'bundle', 'bundles', 'tali', 'slice', 'slices', 'roll', 'rolls', 'bar', 'bars', 'tube', 'tubes',
    ];

    private const CATEGORY_KEYWORDS = [
        'Bakery' => ['pandesal', 'pan de sal', 'bakery', 'panaderia', 'bread', 'loaf', 'ensaymada', 'monay', 'spanish bread', 'cake', 'pastry', 'mamon', 'putok', 'hopia', 'buns', 'croissant', 'donut'],
        'Convenience Store' => ['bottled water', 'water', 'mineral water', 'coke', 'soda', 'softdrink', 'energy drink', 'gatorade', 'ice', 'chips', 'chichirya', 'biscuit', 'candy', 'cup noodles', '7-eleven', '7/11', 'alfamart', 'ministop', 'convenience', 'sari-sari', 'load'],
        'Grocery Store' => ['eggs', 'egg', 'itlog', 'milk', 'gatas', 'rice', 'bigas', 'cooking oil', 'mantika', 'sugar', 'asukal', 'salt', 'asin', 'soy sauce', 'toyo', 'vinegar', 'suka', 'coffee', 'kape', 'detergent', 'soap', 'sabon', 'shampoo', 'toothpaste', 'tissue', 'diaper', 'canned', 'sardines', 'corned beef', 'noodles', 'pancit canton', 'grocery', 'supermarket', 'butter', 'cheese'],
        'Public Market' => ['palengke', 'market', 'wet market', 'fish', 'isda', 'pork', 'baboy', 'chicken', 'manok', 'beef', 'baka', 'vegetable', 'gulay', 'tomato', 'kamatis', 'onion', 'sibuyas', 'garlic', 'bawang', 'ginger', 'luya', 'fruit', 'prutas', 'banana', 'saging', 'mango', 'mangga', 'kangkong', 'talong', 'kalabasa', 'sitaw', 'calamansi'],
        'Fast Food' => ['jollibee', 'mcdo', 'mcdonald', 'kfc', 'chowking', 'mang inasal', 'greenwich', 'burger', 'fries', 'chickenjoy', 'spaghetti', 'milk tea', 'milktea', 'pizza', 'fast food', 'fastfood'],
        'Restaurant' => ['silog', 'tapsilog', 'ulam', 'karinderya', 'carinderia', 'eatery', 'restaurant', 'lugaw', 'goto', 'mami', 'bulalo', 'sinigang', 'adobo', 'lechon', 'sisig', 'pansit', 'palabok', 'bbq', 'barbecue', 'inihaw'],
        'Pharmacy' => ['medicine', 'gamot', 'biogesic', 'paracetamol', 'neozep', 'bioflu', 'vitamin', 'alcohol', 'band-aid', 'bandage', 'pharmacy', 'drugstore', 'mercury drug', 'watsons', 'generics', 'ointment', 'betadine', 'mask'],
        'Local Stall' => ['stall', 'tindahan', 'kiosk', 'banana cue', 'turon', 'kwek-kwek', 'fishball', 'taho', 'halo-halo', 'ihaw', 'street food', 'talipapa'],
        'General Merchandise' => ['battery', 'tape', 'envelope', 'folder', 'bond paper', 'ballpen', 'notebook', 'bulb', 'extension', 'charger', 'cable', 'hardware', 'school supplies', 'umbrella', 'payong'],
    ];

    private const KNOWN_BRANDS = [
        'Jollibee', 'McDonald\'s', 'McDo', 'KFC', 'Chowking', 'Mang Inasal', 'Greenwich', 'Red Ribbon', 'Goldilocks',
        'Starbucks', 'Dunkin', '7-Eleven', 'Alfamart', 'Ministop', 'Puregold', 'SM Supermarket', 'Savemore',
        'Mercury Drug', 'Watsons', 'Southstar Drug', 'The Generics Pharmacy',
        'Coca-Cola', 'Coke', 'Sprite', 'Royal', 'Pepsi', 'Mountain Dew', 'Gatorade', 'Pocari Sweat', 'Wilkins', 'Nature\'s Spring', 'Absolute',
        'Nescafe', 'Kopiko', 'Milo', 'Bear Brand', 'Alaska', 'Nestle', 'Selecta', 'Magnolia',
        'Lucky Me', 'Pancit Canton', 'Argentina', 'Century Tuna', '555', 'Ligo', 'Mega', 'Purefoods', 'Tender Juicy', 'CDO',
        'Datu Puti', 'Silver Swan', 'UFC', 'Del Monte', 'Knorr', 'Maggi', 'Gardenia', 'SkyFlakes', 'Rebisco',
        'Surf', 'Tide', 'Ariel', 'Downy', 'Joy', 'Safeguard', 'Palmolive', 'Colgate', 'Close Up', 'Biogesic', 'Neozep', 'Bioflu',
    ];

    private const INSTRUCTION_PATTERNS = [
        '/\b(deliver\s+(?:everything|all|it|them|this)?\s*(?:to|at|sa)\b[^.!?\n]*)/i',
        '/\b(pakideliver\b[^.!?\n]*)/i',
        '/\b(i-?deliver\b[^.!?\n]*)/i',
        '/\b(call\s+(?:me|when|before|upon)\b[^.!?\n]*)/i',
        '/\b(text\s+(?:me|when|before)\b[^.!?\n]*)/i',
        '/\b(tawag(?:an)?\b[^.!?\n]*)/i',
        '/\b(leave\s+(?:at|with)\b[^.!?\n]*)/i',
        '/\b(knock\b[^.!?\n]*|ring\s+the\s+bell\b[^.!?\n]*)/i',
        '/\b(bring\s+change\s+for\b[^.!?\n]*|may\s+sukli\b[^.!?\n]*)/i',
        '/\b(ask\s+for\s+receipt\b[^.!?\n]*|hingi\s+ng\s+resibo\b[^.!?\n]*)/i',
        '/\b(no\s+spicy\b[^.!?\n]*|walang\s+anghang\b[^.!?\n]*|separate\s+bag\b[^.!?\n]*)/i',
    ];

    /**
     * Parse a natural-language customer request into structured item suggestions and instructions.
     *
     * @return array{items: array<int, array<string, mixed>>, instructions: array<int, string>, suggested_categories: array<int, string>}
     */
    public static function parse(string $rawNote): array
    {
        $note = trim(preg_replace('/\r\n|\r/', "\n", $rawNote) ?? '');
        if ($note === '') {
            return [
                'items' => [],
                'instructions' => [],
                'suggested_categories' => [],
            ];
        }

        $instructions = [];
        $working = $note;

        // 1. Extract explicit delivery/handling instructions without erasing item clauses
        foreach (self::INSTRUCTION_PATTERNS as $pattern) {
            if (preg_match_all($pattern, $working, $matches)) {
                foreach ($matches[0] as $match) {
                    $cleanInstr = trim($match, " \t\n\r\0\x0B,.;:");
                    if ($cleanInstr !== '' && !in_array($cleanInstr, $instructions, true)) {
                        $instructions[] = ucfirst($cleanInstr);
                    }
                    $working = str_ireplace($match, ' ', $working);
                }
            }
        }

        // 2. Remove polite lead-in phrases
        $working = preg_replace(
            '/^\s*(?:please|pls|plz|kindly|can you|could you|paki(?:suyo)?|pabili(?:\s+po|\s+naman)?|bili(?:\s+po)?)\s+(?:buy|get|pick\s*up|order|grab|bili|bilhan\s+mo\s+ako\s+ng)?\s*/i',
            '',
            $working
        ) ?? $working;

        // 3. Split into candidate segments by newlines, semicolons, bullets, commas, and conjunctions ("and", "at", "plus")
        $working = preg_replace('/\n[\-\*\•\d\.\)]+\s*/u', "\n", $working) ?? $working;
        $rawSegments = preg_split('/(?:[\n;•]+|\s*,\s*(?:and\s+)?|\s+(?:and|plus|pati)\s+)/i', $working) ?: [];

        $items = [];
        $categoriesFound = [];
        $storesFound = [];

        foreach ($rawSegments as $segment) {
            $seg = trim($segment, " \t\n\r\0\x0B,.;:-");
            if ($seg === '' || mb_strlen($seg) < 2) {
                continue;
            }

            // Strip remaining lead-in verbs inside a clause
            $seg = preg_replace('/^(?:please|pls|paki|pabili(?:\s+po)?|buy|get|pick\s*up|order|also(?:\s+get|\s+buy)?|then(?:\s+get|\s+buy)?)\s+(?:ng\s+|na\s+)?/i', '', $seg) ?? $seg;
            $seg = trim($seg);

            // Skip purely conversational/delivery clauses
            if ($seg === '' || preg_match('/^(?:deliver|pakideliver|thank\s+you|thanks|salamat|asap|urgent|to\s+my\s+house|sa\s+bahay)$/i', $seg)) {
                continue;
            }

            $parsed = self::parseSegment($seg);
            if ($parsed !== null) {
                $items[] = $parsed;
                if (!empty($parsed['suggested_category']) && !in_array($parsed['suggested_category'], $categoriesFound, true)) {
                    $categoriesFound[] = $parsed['suggested_category'];
                }
                if (!empty($parsed['preferred_store']) && !in_array($parsed['preferred_store'], $storesFound, true)) {
                    $storesFound[] = $parsed['preferred_store'];
                }
            }
        }

        return [
            'items' => $items,
            'instructions' => $instructions,
            'suggested_categories' => $categoriesFound,
            'suggested_stores' => $storesFound,
        ];
    }

    private static function parseSegment(string $segment): ?array
    {
        $originalSeg = $segment;
        $storeHint = '';
        $specHints = [];

        // Extract store/location hint like "from a nearby bakery" or "sa palengke" or "at 7-Eleven"
        if (preg_match('/\b(?:from|at|sa)\s+((?:a\s+|an\s+|the\s+|nearby\s+|nearest\s+|malapit\s+na\s+)?[^,;]+)$/i', $segment, $m)) {
            $candidateHint = trim($m[1]);
            // Avoid stripping flavor/spec like "in can" or "at room temp"
            if (mb_strlen($candidateHint) >= 3) {
                $storeHint = $candidateHint;
                $segment = trim(substr($segment, 0, (int) strpos($segment, $m[0])));
            }
        }

        // Extract parenthetical specifications like "(brand X)" or "(cold, no ice)"
        if (preg_match_all('/\(([^)]+)\)/', $segment, $pm)) {
            foreach ($pm[1] as $pText) {
                $specHints[] = trim($pText);
            }
            $segment = trim(preg_replace('/\([^)]+\)/', '', $segment) ?? $segment);
        }

        // Extract quantity
        $quantity = null;
        $unit = null;

        // Pattern A: fraction like "1/2 kilo pork" or "1.5 kg" or "10x pandesal" or "10 regular pandesal"
        if (preg_match('/^(\d+(?:\.\d+)?|\d+\s*\/\s*\d+)\s*(?:x\b|×)?\s*(.*)$/iu', $segment, $qm)) {
            $rawQty = str_replace(' ', '', $qm[1]);
            if (str_contains($rawQty, '/')) {
                [$num, $den] = explode('/', $rawQty, 2);
                $quantity = ((float) $den > 0) ? round((float) $num / (float) $den, 2) : null;
            } else {
                $quantity = (float) $rawQty;
            }
            $segment = trim($qm[2]);
        } else {
            // Pattern B: English / Filipino word numbers ("two bottled waters", "half dozen eggs", "dalawang bote")
            $wordKeys = array_keys(self::WORD_NUMBERS);
            usort($wordKeys, fn(string $a, string $b): int => strlen($b) <=> strlen($a));
            $wordPattern = '/^(' . implode('|', array_map(fn(string $w): string => preg_quote($w, '/'), $wordKeys)) . ')\b\s*(.*)$/iu';
            if (preg_match($wordPattern, $segment, $wm)) {
                $wordKey = strtolower($wm[1]);
                // Only treat "a"/"an" as quantity 1 when followed by a unit or specific item (not "a nearby bakery")
                if (!in_array($wordKey, ['a', 'an'], true) || mb_strlen(trim($wm[2])) > 2) {
                    $quantity = (float) self::WORD_NUMBERS[$wordKey];
                    $segment = trim($wm[2]);
                }
            }
        }

        // Extract unit immediately following quantity
        $unitPattern = '/^(' . implode('|', array_map(fn(string $u): string => preg_quote($u, '/'), self::UNITS)) . ')\b(?:\s+(?:of|ng|na))?\s*(.*)$/iu';
        if (preg_match($unitPattern, $segment, $um)) {
            $matchedUnit = strtolower($um[1]);
            $rest = trim($um[2]);
            // Special case: "bottled waters" -> keep "bottled water" as item_name and unit="bottle"
            if ($matchedUnit === 'bottled') {
                $unit = 'bottle';
                $segment = 'bottled ' . $rest;
            } elseif ($rest !== '') {
                $unit = self::normalizeUnit($matchedUnit);
                $segment = $rest;
            }
        }

        // Clean leftover connectors ("of ", "ng ", "na ")
        $segment = trim(preg_replace('/^(?:of|ng|na)\s+/i', '', $segment) ?? $segment);

        // Extract inline descriptor adjectives into specifications if clearly modifier words
        if (preg_match('/\b(cold|iced|hot|warm|large|medium|small|regular|extra\s+large|unsweetened|sugar[\-\s]?free|diet|zero|spicy|original|fresh|ripe|green)\b/i', $segment, $dm)) {
            // Keep the item readable while noting the preference in specifications
            $specHints[] = ucfirst(strtolower(trim($dm[1])));
        }

        // Detect known preferred brand or store mentioned in the clause
        $preferredBrand = self::detectKnownBrand($originalSeg);
        $preferredStore = '';
        if ($storeHint !== '') {
            $cleanStore = trim(preg_replace('/^(?:a\s+|an\s+|the\s+|nearby\s+|nearest\s+|malapit\s+na\s+)/i', '', $storeHint) ?? $storeHint);
            $preferredStore = mb_strtoupper(mb_substr($cleanStore, 0, 1)) . mb_substr($cleanStore, 1);
            $specHints[] = 'Preferred store: ' . $preferredStore;
        }

        $itemName = trim($segment, " \t\n\r\0\x0B,.;:-");
        if ($itemName === '' || mb_strlen($itemName) < 2) {
            return null;
        }

        // Capitalize first letter cleanly
        $itemName = mb_strtoupper(mb_substr($itemName, 0, 1)) . mb_substr($itemName, 1);

        $suggestedCategory = ($storeHint !== '' && self::inferCategory($storeHint) !== 'Other')
            ? self::inferCategory($storeHint)
            : self::inferCategory($originalSeg);

        return [
            'item_name' => $itemName,
            'quantity' => $quantity, // NULL if not explicitly stated in note (never invented!)
            'unit' => $unit ?? ($quantity !== null ? 'pcs' : null),
            'specifications' => implode('; ', array_unique(array_filter($specHints))),
            'preferred_brand' => $preferredBrand,
            'preferred_store' => $preferredStore,
            'suggested_category' => $suggestedCategory,
            'quantity_inferred' => $quantity !== null,
        ];
    }

    private static function detectKnownBrand(string $text): string
    {
        foreach (self::KNOWN_BRANDS as $brand) {
            if (stripos($text, $brand) !== false) {
                return $brand;
            }
        }
        return '';
    }

    private static function normalizeUnit(string $raw): string
    {
        return match ($raw) {
            'pc', 'pcs', 'piece', 'pieces', 'piraso' => 'pcs',
            'pack', 'packs', 'pakete', 'balot' => 'pack',
            'bottle', 'bottles', 'bottled', 'bote' => 'bottle',
            'box', 'boxes', 'kahon' => 'box',
            'bag', 'bags', 'supot' => 'bag',
            'can', 'cans', 'lata' => 'can',
            'tray', 'trays' => 'tray',
            'loaf', 'loaves' => 'loaf',
            'kg', 'kilo', 'kilos', 'kilogram', 'kilograms' => 'kg',
            'g', 'gram', 'grams' => 'g',
            'l', 'liter', 'liters', 'litre', 'litres' => 'L',
            'sachet', 'sachets' => 'sachet',
            'cup', 'cups' => 'cup',
            'order', 'orders', 'serving', 'servings' => 'order',
            'bundle', 'bundles', 'tali' => 'bundle',
            'slice', 'slices' => 'slice',
            'roll', 'rolls' => 'roll',
            'bar', 'bars' => 'bar',
            'tube', 'tubes' => 'tube',
            default => $raw,
        };
    }

    public static function inferCategory(string $text): string
    {
        $haystack = strtolower($text);
        foreach (self::CATEGORY_KEYWORDS as $category => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($haystack, $kw)) {
                    return $category;
                }
            }
        }
        return 'Other';
    }
}
