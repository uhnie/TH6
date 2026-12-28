<?php
/**
 * BTH6 – Integration flow
 * Run: php src/checkout.php
 */
function envValue(string $key, string $default): string {
    static $env = null;
    if ($env === null) {
        $env = [];
        $path = dirname(__DIR__) . '/.env';
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $env[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
            }
        }
    }
    return $env[$key] ?? getenv($key) ?: $default;
}
function api(string $method, string $base, string $path, string $token, ?array $body = null): array {
    $url = rtrim($base, '/') . '/' . ltrim($path, '/');
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 25,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new RuntimeException("Không kết nối được {$url}: {$error}");
    $data = json_decode($raw, true);
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("API {$method} {$url} trả HTTP {$status}: {$raw}");
    }
    return is_array($data) ? $data : ['raw' => $raw];
}
function firstArray($data): array {
    if (array_is_list($data)) return $data;
    foreach (['data', 'products', 'items', 'result'] as $key) {
        if (isset($data[$key]) && is_array($data[$key])) {
            if (array_is_list($data[$key])) return $data[$key];
            foreach (['data', 'products', 'items'] as $nested) {
                if (isset($data[$key][$nested]) && is_array($data[$key][$nested])) return $data[$key][$nested];
            }
        }
    }
    return [];
}
function productPrice(array $p): float {
    return (float)($p['price'] ?? $p['unit_price'] ?? $p['selling_price'] ?? 0);
}
function productCost(array $p): float {
    return (float)($p['cost'] ?? $p['unit_cost'] ?? $p['import_price'] ?? $p['cost_price'] ?? 0);
}
function productStock(array $p): ?int {
    foreach (['stock_quantity', 'quantity', 'stock', 'inventory'] as $k) if (isset($p[$k])) return (int)$p[$k];
    return null;
}
function productId(array $p): int {
    return (int)($p['id'] ?? $p['product_id'] ?? 0);
}
function pickId(array $data, array $keys): int {
    foreach ($keys as $key) if (isset($data[$key]) && is_numeric($data[$key])) return (int)$data[$key];
    if (isset($data['data']) && is_array($data['data'])) return pickId($data['data'], $keys);
    return 0;
}
function logStep(string $message): void { echo "\n==> {$message}\n"; }

$auth = rtrim(envValue('AUTH_URL', 'http://127.0.0.1:8000'), '/');
$product = rtrim(envValue('PRODUCT_URL', 'http://127.0.0.1:8001'), '/');
$order = rtrim(envValue('ORDER_URL', 'http://127.0.0.1:8002'), '/');
$report = rtrim(envValue('REPORT_URL', 'http://127.0.0.1:8003'), '/');
$token = envValue('JWT_TOKEN', '');
if ($token === '' || $token === 'PASTE_VALID_JWT_HERE') {
    fwrite(STDERR, "Vui lòng điền JWT_TOKEN trong file .env (lấy từ TH2).\n");
    exit(1);
}
$purchase = [
    'customer_name' => 'Nguyen Van A',
    'customer_email' => 'a@example.com',
    'items' => [
        ['product_id' => 1, 'quantity' => 1],
    ],
];

try {
    logStep('1. Lấy danh sách sản phẩm từ TH3');
    $productResponse = api('GET', $product, '/products', $token);
    $products = firstArray($productResponse);
    if (!$products) throw new RuntimeException('Không đọc được danh sách sản phẩm. Kiểm tra cấu trúc response GET /products.');
    $catalog = [];
    foreach ($products as $p) if (is_array($p)) $catalog[productId($p)] = $p;

    $reportItems = [];
    foreach ($purchase['items'] as $item) {
        $id = (int)$item['product_id'];
        $qty = (int)$item['quantity'];
        if (!isset($catalog[$id])) throw new RuntimeException("Không tìm thấy product_id={$id} trong danh sách sản phẩm.");
        if ($qty < 1) throw new RuntimeException("Số lượng không hợp lệ cho product_id={$id}.");
        $p = $catalog[$id];
        $stock = productStock($p);
        if ($stock !== null && $stock < $qty) throw new RuntimeException("Sản phẩm {$id} không đủ tồn kho (còn {$stock}, cần {$qty}).");
        $price = productPrice($p);
        $cost = productCost($p);
        if ($price <= 0) throw new RuntimeException("Không xác định được giá bán của sản phẩm {$id}; chỉnh productPrice() theo response TH3.");
        $reportItems[] = [
            'product_id' => $id, 'quantity' => $qty, 'unit_price' => $price,
            'total_sold' => $qty, 'revenue' => round($price * $qty, 2),
            'cost' => round($cost * $qty, 2),
        ];
    }

    logStep('2. Tạo đơn hàng tại TH4');
    $orderPayload = [
        'customer_name' => $purchase['customer_name'],
        'customer_email' => $purchase['customer_email'],
    ];
    $createdOrder = api('POST', $order, '/orders', $token, $orderPayload);
    $orderId = pickId($createdOrder, ['id', 'order_id']);
    if (!$orderId) throw new RuntimeException('Không lấy được ID đơn hàng từ response POST /orders. Kiểm tra response và chỉnh pickId().');
    echo "Order ID: {$orderId}\n";

    logStep('3. Thêm từng sản phẩm vào đơn hàng');
    foreach ($reportItems as $item) {
        api('POST', $order, '/order_items', $token, [
            'order_id' => $orderId,
            'product_id' => $item['product_id'],
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
        ]);
    }

    logStep('4. Cập nhật tồn kho tại TH3');
    foreach ($reportItems as $item) {
        $old = productStock($catalog[$item['product_id']]);
        if ($old === null) throw new RuntimeException('Không xác định được trường tồn kho. Chỉnh productStock() theo response TH3.');
        // Đề BTH6 yêu cầu PUT /products/{id}; payload giả định dùng stock_quantity.
        api('PUT', $product, '/products/' . $item['product_id'], $token, [
            'stock_quantity' => $old - $item['quantity'],
        ]);
    }

    logStep('5. Cập nhật trạng thái đơn hàng');
    api('PUT', $order, '/orders/' . $orderId, $token, ['status' => 'completed']);

    logStep('6. Tạo báo cáo đơn hàng tại TH5');
    $totalRevenue = 0.0; $totalCost = 0.0;
    foreach ($reportItems as $item) { $totalRevenue += $item['revenue']; $totalCost += $item['cost']; }
    $orderReport = api('POST', $report, '/reports/orders', $token, [
        'order_id' => $orderId,
        'total_revenue' => round($totalRevenue, 2),
        'total_cost' => round($totalCost, 2),
        'total_profit' => round($totalRevenue - $totalCost, 2),
    ]);
    $orderReportId = pickId($orderReport, ['id', 'order_report_id']);

    logStep('7. Tạo báo cáo sản phẩm tại TH5');
    foreach ($reportItems as $item) {
        $payload = [
            'order_report_id' => $orderReportId,
            'product_id' => $item['product_id'],
            'total_sold' => $item['total_sold'],
            'revenue' => $item['revenue'],
            'cost' => $item['cost'],
            'profit' => round($item['revenue'] - $item['cost'], 2),
        ];
        api('POST', $report, '/reports/products', $token, $payload);
    }

    echo "\nHOÀN TẤT: Quy trình mua hàng và tạo báo cáo đã được gọi thành công.\n";
    echo "Order ID: {$orderId}; Order Report ID: " . ($orderReportId ?: 'không nhận được trong response') . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "\nTHẤT BẠI: " . $e->getMessage() . "\n");
    exit(1);
}
