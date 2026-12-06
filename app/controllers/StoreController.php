<?php

declare(strict_types=1);

class StoreController extends BaseController
{
    /**
     * Store search & map discovery belongs strictly to Rider & Administrator panels (not Customer).
     */
    private function requireRiderOrAdmin(bool $json = false): void
    {
        $this->requireLogin();
        if (Session::isCustomer()) {
            if ($json) {
                $this->jsonResponse(['ok' => false, 'error' => 'Store search is available only in the Rider and Administrator panels.'], 403);
            }
            Session::setFlash('error', 'Store search is only available in the Rider Workspace.');
            $this->redirect('index.php?page=portal');
        }
    }

    public function index(): void
    {
        $this->requireRiderOrAdmin();

        $serviceArea = Setting::getActiveServiceArea();
        $defaultLat = (float) $serviceArea['center_lat'];
        $defaultLng = (float) $serviceArea['center_lng'];

        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'category' => trim((string) ($_GET['category'] ?? '')),
            'locality' => trim((string) ($_GET['locality'] ?? '')),
            'lat' => $_GET['lat'] ?? '',
            'lng' => $_GET['lng'] ?? '',
            'service_area' => $serviceArea,
        ];

        $latNum = (is_numeric($filters['lat']) && StoreDiscoveryService::isWithinCountry((float) $filters['lat'], (float) ($filters['lng'] ?: 0), null, (string) $serviceArea['country_code']))
            ? (float) $filters['lat']
            : $defaultLat;
        $lngNum = (is_numeric($filters['lng']) && StoreDiscoveryService::isWithinCountry($latNum, (float) $filters['lng'], null, (string) $serviceArea['country_code']))
            ? (float) $filters['lng']
            : $defaultLng;

        $estModel = new Establishment();
        $stores = $estModel->search($filters);
        $productMatches = ($filters['q'] !== '')
            ? $estModel->searchProductsAcrossStores($filters['q'], $latNum, $lngNum, 15, $serviceArea)
            : [];
        $inferredCategory = ($filters['q'] !== '') ? OrderNoteParser::inferCategory($filters['q']) : 'Other';

        $selectedStoreId = (int) ($_GET['store_id'] ?? 0);
        $productQuery = trim((string) ($_GET['pq'] ?? ''));
        $selectedStore = $selectedStoreId > 0 ? $estModel->findWithProducts($selectedStoreId, $productQuery) : null;

        $activeOrders = Session::isRider()
            ? (new CustomerOrder())->getActiveForRiderShort((int) Session::riderId())
            : (new CustomerOrder())->getFiltered(['status' => 'Received']);

        $this->render('store_discovery_view', [
            'pageTitle' => Session::isRider() ? 'Find Stores' : 'Establishments & Catalogs',
            'pageSubtitle' => 'Search establishments and products within ' . $serviceArea['city'] . ', ' . $serviceArea['province'],
            'stores' => $stores,
            'productMatches' => $productMatches,
            'inferredCategory' => $inferredCategory,
            'selectedStore' => $selectedStore,
            'productQuery' => $productQuery,
            'filters' => $filters,
            'serviceArea' => $serviceArea,
            'cityPresets' => Setting::PH_CITY_PRESETS,
            'categories' => Establishment::CATEGORIES,
            'sourceLabels' => Establishment::SOURCE_LABELS,
            'availabilityLabels' => Establishment::AVAILABILITY_LABELS,
            'activeOrders' => $activeOrders,
            'preselectedOrderId' => (int) ($_GET['order_id'] ?? 0),
            'csrfToken' => Session::csrfToken(),
            'defaultLat' => $latNum,
            'defaultLng' => $lngNum,
            'tileUrl' => Config::mapTileUrl(),
            'tileAttribution' => Config::mapTileAttribution(),
            'overpassEnabled' => Config::overpassEnabled(),
            'loadLeaflet' => true,
        ]);
    }

    /**
     * Switch the rider's active operating service area (strictly separate from customer delivery destination).
     */
    public function setServiceArea(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $returnTo = trim((string) ($_POST['return_to'] ?? 'stores'));
        $returnUrl = match ($returnTo) {
            'dashboard' => 'index.php?page=dashboard',
            'workspace' => 'index.php?page=workspace',
            default => 'index.php?page=stores',
        };
        $this->requireCsrf($returnUrl);

        if (!empty($_POST['reset_default'])) {
            Session::clearRiderServiceArea();
            Session::setFlash('success', 'Restored default operating service area.');
            $this->redirect($returnUrl);
        }

        $presetCity = trim((string) ($_POST['preset_city'] ?? ''));
        $customCity = trim((string) ($_POST['custom_city'] ?? ''));
        $customProvince = trim((string) ($_POST['custom_province'] ?? ''));
        $radiusKm = is_numeric($_POST['radius_km'] ?? '') ? max(2.0, min(60.0, (float) $_POST['radius_km'])) : 15.0;

        if ($presetCity !== '' && isset(Setting::PH_CITY_PRESETS[$presetCity])) {
            $meta = Setting::PH_CITY_PRESETS[$presetCity];
            Session::setRiderServiceArea([
                'city' => $presetCity,
                'province' => $meta['province'],
                'center_lat' => $meta['lat'],
                'center_lng' => $meta['lng'],
                'radius_km' => $radiusKm,
                'strict_bounds' => true,
            ]);
            Session::setFlash('success', "Active search area switched to {$presetCity}, {$meta['province']} (Philippines).");
            $this->redirect($returnUrl);
        }

        if ($customCity !== '') {
            $resolved = (new StoreDiscoveryService())->resolveCityCenter($customCity, $customProvince, 'ph');
            if ($resolved === null) {
                Session::setFlash('error', "Could not locate '{$customCity}' inside the Philippines. Select a preset city or check the spelling.");
                $this->redirect($returnUrl);
            }
            Session::setRiderServiceArea([
                'city' => $customCity,
                'province' => $customProvince !== '' ? $customProvince : 'Philippines',
                'center_lat' => $resolved['lat'],
                'center_lng' => $resolved['lng'],
                'radius_km' => $radiusKm,
                'strict_bounds' => true,
            ]);
            Session::setFlash('success', "Active search area switched to {$customCity}" . ($customProvince !== '' ? ", {$customProvince}" : '') . ' (Philippines).');
            $this->redirect($returnUrl);
        }

        Session::setFlash('error', 'Choose an operating city or municipality in the Philippines.');
        $this->redirect($returnUrl);
    }

    /**
     * Fast live autocomplete suggestions restricted strictly to the active Philippine service area.
     */
    public function suggestJson(): void
    {
        $this->requireRiderOrAdmin(true);

        $serviceArea = Setting::getActiveServiceArea();
        $q = trim((string) ($_GET['q'] ?? ''));
        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : (float) $serviceArea['center_lat'];
        $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : (float) $serviceArea['center_lng'];
        $includeLive = ($_GET['live'] ?? '0') === '1';

        if (!StoreDiscoveryService::isWithinCountry($lat, $lng, null, (string) $serviceArea['country_code'])) {
            $lat = (float) $serviceArea['center_lat'];
            $lng = (float) $serviceArea['center_lng'];
        }

        if (mb_strlen($q) < 2) {
            $this->jsonResponse(['ok' => true, 'local' => [], 'products' => [], 'external' => [], 'inferred_category' => 'Other', 'area_label' => $serviceArea['city'] . ', ' . $serviceArea['province']]);
        }

        $estModel = new Establishment();
        $local = array_slice($estModel->search(['q' => $q, 'lat' => $lat, 'lng' => $lng, 'service_area' => $serviceArea]), 0, 8);
        $products = $estModel->searchProductsAcrossStores($q, $lat, $lng, 6, $serviceArea);
        $inferredCat = OrderNoteParser::inferCategory($q);

        $external = [];
        $notice = '';
        if ($includeLive) {
            $ext = (new StoreDiscoveryService())->searchEstablishments($q, $lat, $lng, '', $serviceArea);
            $external = array_slice($ext['places'], 0, 6);
            $notice = $ext['notice'];
        }

        $this->jsonResponse([
            'ok' => true,
            'local' => $local,
            'products' => $products,
            'external' => $external,
            'inferred_category' => $inferredCat,
            'area_label' => $serviceArea['city'] . ', ' . $serviceArea['province'],
            'notice' => $notice,
        ]);
    }

    public function discoverJson(): void
    {
        $this->requireRiderOrAdmin(true);

        $serviceArea = Setting::getActiveServiceArea();
        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : (float) $serviceArea['center_lat'];
        $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : (float) $serviceArea['center_lng'];
        if (!StoreDiscoveryService::isWithinCountry($lat, $lng, null, (string) $serviceArea['country_code'])) {
            $lat = (float) $serviceArea['center_lat'];
            $lng = (float) $serviceArea['center_lng'];
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));
        $includeExternal = ($_GET['live'] ?? '1') === '1';

        $estModel = new Establishment();
        $localStores = $estModel->search([
            'q' => $q,
            'category' => $category,
            'lat' => $lat,
            'lng' => $lng,
            'service_area' => $serviceArea,
        ]);
        $productMatches = ($q !== '') ? $estModel->searchProductsAcrossStores($q, $lat, $lng, 12, $serviceArea) : [];

        $externalPlaces = [];
        $notice = '';
        $outsideExcluded = 0;
        if ($includeExternal) {
            $svc = new StoreDiscoveryService();
            $ext = $svc->searchEstablishments($q, $lat, $lng, $category, $serviceArea);
            $externalPlaces = $ext['places'];
            $notice = $ext['notice'];
            $outsideExcluded = (int) ($ext['outside_area_excluded'] ?? 0);
        }

        $this->jsonResponse([
            'ok' => true,
            'local' => $localStores,
            'products' => $productMatches,
            'external' => $externalPlaces,
            'outside_area_excluded' => $outsideExcluded,
            'area_label' => $serviceArea['city'] . ', ' . $serviceArea['province'],
            'inferred_category' => $q !== '' ? OrderNoteParser::inferCategory($q) : 'Other',
            'notice' => $notice,
        ]);
    }

    public function geocodeJson(): void
    {
        $this->requireLogin();
        $serviceArea = Setting::getActiveServiceArea();
        $q = trim((string) ($_GET['q'] ?? ''));
        $res = (new StoreDiscoveryService())->geocodeAddress($q, $serviceArea);
        $this->jsonResponse($res);
    }

    /**
     * Alias for geocodeJson used by Customer Portal address autocomplete fields.
     */
    public function searchAddressJson(): void
    {
        $this->geocodeJson();
    }

    /**
     * One-click selection of an external search result branch: saves (deduplicated) into MEMOLOG
     * and optionally links it directly to the active customer order.
     */
    public function selectExternalForOrder(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=stores' . ($orderId > 0 ? '&order_id=' . $orderId : '');
        $this->requireCsrf($fallback);

        $name = trim((string) ($_POST['name'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        if ($name === '' || $address === '') {
            Session::setFlash('error', 'Establishment name and address are required.');
            $this->redirect($fallback);
        }

        try {
            $estId = (new Establishment())->createEstablishment([
                'name' => $name,
                'category' => $_POST['category'] ?? 'Other',
                'address' => $address,
                'locality' => $_POST['locality'] ?? '',
                'latitude' => $_POST['latitude'] ?? null,
                'longitude' => $_POST['longitude'] ?? null,
                'contact_no' => $_POST['contact_no'] ?? '',
                'info_source' => 'map_provider',
                'external_place_id' => $_POST['external_place_id'] ?? '',
                'notes' => 'Selected from place search directory (product stock unverified)',
            ], (int) Session::userId());

            if ($orderId > 0) {
                $orderModel = new CustomerOrder();
                $order = $orderModel->find($orderId);
                if ($order && (Session::isAdmin() || (int) $order['rider_id'] === (int) Session::riderId())) {
                    $orderModel->attachStop($orderId, $estId, '', '', [], (int) Session::userId(), true);
                    Session::setFlash('success', "Selected '{$name}' and linked it to order {$order['order_code']}.");
                    if (Session::isRider() && !empty($_POST['go_workspace'])) {
                        $this->redirect('index.php?page=workspace&open=' . $orderId);
                    }
                }
            } else {
                Session::setFlash('success', "Saved '{$name}' to MEMOLOG directory.");
            }

            $this->redirect('index.php?page=stores&store_id=' . $estId . ($orderId > 0 ? '&order_id=' . $orderId : ''));
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect($fallback);
        }
    }

    public function createStore(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $this->requireCsrf('index.php?page=stores');

        $name = trim((string) ($_POST['name'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        $validator = new Validator();
        $validator->required('name', $name, 'Establishment name')
                  ->required('address', $address, 'Address');

        if ($validator->fails()) {
            Session::setFlash('error', $validator->firstError());
            $this->redirect('index.php?page=stores');
        }

        $infoSource = trim((string) ($_POST['info_source'] ?? ''));
        if ($infoSource === '') {
            $infoSource = Session::isAdmin() ? 'merchant_catalog' : 'rider_manual';
        }

        try {
            $estId = (new Establishment())->createEstablishment([
                'name' => $name,
                'category' => $_POST['category'] ?? 'Other',
                'address' => $address,
                'locality' => $_POST['locality'] ?? '',
                'latitude' => $_POST['latitude'] ?? null,
                'longitude' => $_POST['longitude'] ?? null,
                'contact_no' => $_POST['contact_no'] ?? '',
                'info_source' => $infoSource,
                'external_place_id' => $_POST['external_place_id'] ?? '',
                'notes' => $_POST['notes'] ?? '',
            ], (int) Session::userId());

            $orderId = (int) ($_POST['order_id'] ?? 0);
            if ($orderId > 0) {
                $orderModel = new CustomerOrder();
                $order = $orderModel->find($orderId);
                if ($order && (Session::isAdmin() || (int) $order['rider_id'] === (int) Session::riderId())) {
                    $orderModel->attachStop($orderId, $estId, '', '', [], (int) Session::userId(), true);
                    Session::setFlash('success', "Establishment '{$name}' saved and linked to your active order.");
                    $this->redirect('index.php?page=workspace&open=' . $orderId);
                }
            }

            Session::setFlash('success', "Establishment '{$name}' saved to MEMOLOG.");
            $this->redirect('index.php?page=stores&store_id=' . $estId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=stores');
        }
    }

    public function addProduct(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $estId = (int) ($_POST['establishment_id'] ?? 0);
        $fallback = 'index.php?page=stores' . ($estId > 0 ? '&store_id=' . $estId : '');
        $this->requireCsrf($fallback);

        $productName = trim((string) ($_POST['product_name'] ?? ''));
        if ($estId <= 0 || $productName === '') {
            Session::setFlash('error', 'Establishment and product name are required.');
            $this->redirect($fallback);
        }

        try {
            (new Establishment())->addProduct($estId, [
                'product_name' => $productName,
                'category' => $_POST['category'] ?? '',
                'description' => $_POST['description'] ?? '',
                'unit_label' => $_POST['unit_label'] ?? '',
                'reference_price' => $_POST['reference_price'] ?? '',
                'info_source' => $_POST['info_source'] ?? (Session::isAdmin() ? 'merchant_catalog' : 'rider_reported'),
                'availability_status' => $_POST['availability_status'] ?? 'unverified',
            ], (int) Session::userId(), Session::isAdmin());
            Session::setFlash('success', "Product '{$productName}' added to store listing.");
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=stores&store_id=' . $estId);
    }

    public function attachToOrder(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $estId = (int) ($_POST['establishment_id'] ?? 0);
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=stores' . ($estId > 0 ? '&store_id=' . $estId : '');
        $this->requireCsrf($fallback);

        if ($orderId <= 0 || $estId <= 0) {
            Session::setFlash('error', 'Select both an establishment and an active customer order.');
            $this->redirect($fallback);
        }

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order || (!Session::isAdmin() && (int) $order['rider_id'] !== (int) Session::riderId())) {
            Session::setFlash('error', 'You do not have access to the selected customer order.');
            $this->redirect($fallback);
        }

        try {
            $stopId = $orderModel->attachStop($orderId, $estId, '', '', [], (int) Session::userId(), true);

            // Optionally add a selected catalog product or custom requested item directly to the order & stop
            $customItem = trim((string) ($_POST['item_name'] ?? ''));
            if ($customItem !== '') {
                $orderModel->addItem($orderId, [
                    'stop_id' => $stopId,
                    'establishment_id' => $estId,
                    'product_id' => (int) ($_POST['product_id'] ?? 0) ?: null,
                    'item_name' => $customItem,
                    'quantity' => $_POST['quantity'] ?? null,
                    'unit' => $_POST['unit'] ?? '',
                    'specifications' => $_POST['specifications'] ?? '',
                    'item_source' => $_POST['item_source'] ?? 'merchant_catalog',
                    'is_custom_task' => !empty($_POST['is_custom_task']),
                ], (int) Session::userId());
                Session::setFlash('success', "Added '{$customItem}' and linked store to order {$order['order_code']}.");
            } else {
                Session::setFlash('success', "Establishment linked to order {$order['order_code']}. Matching items were associated automatically.");
            }

            if (!empty($_POST['go_workspace']) && Session::isRider()) {
                $this->redirect('index.php?page=workspace&open=' . $orderId);
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=stores&store_id=' . $estId . '&order_id=' . $orderId);
    }
}
