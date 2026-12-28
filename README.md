## 1. Cấu trúc

- `src/checkout.php`: chạy thử quy trình mua hàng bằng PHP cURL.
- `postman/BTH6_Integration.postman_collection.json`: collection kiểm thử từng API.
- `postman/BTH6_Environment.postman_environment.json`: biến môi trường mẫu.
- `.env.example`: cấu hình URL/token cho script PHP.

## 2. Cấu hình

1. Cài PHP có extension `curl`.
2. Sao chép `.env.example` thành `.env`.
3. Điền `JWT_TOKEN` bằng token lấy từ TH2.
4. Kiểm tra endpoint thực tế của từng service. Bộ bài mẫu dùng các đường dẫn theo đề BTH6:
   - Product: `GET /products`, `PUT /products/{id}`
   - Order: `POST /orders`, `POST /order_items`, `PUT /orders/{id}`
   - Reporting: `POST /reports/orders`, `POST /reports/products`

## 3. Chạy quy trình mẫu

Từ thư mục này:
```bash
php src/checkout.php
```
Script thực hiện theo thứ tự:
1. Lấy danh sách sản phẩm từ TH3.
2. Tạo đơn hàng ở TH4.
3. Thêm từng sản phẩm vào đơn hàng.
4. Cập nhật tồn kho ở TH3.
5. Cập nhật trạng thái đơn hàng thành `completed`.
6. Tạo báo cáo đơn hàng và báo cáo sản phẩm ở TH5.

## 4. Dữ liệu đầu vào
Sửa mảng `$purchase` trong `src/checkout.php`:

```php
$purchase = [
    'customer_name' => 'Nguyen Van A',
    'customer_email' => 'a@example.com',
    'items' => [
        ['product_id' => 1, 'quantity' => 2],
    ],
];
```

`unit_price` và `cost` được lấy từ dữ liệu sản phẩm trả về bởi TH3. Script có kiểm tra tồn kho trước khi tạo đơn. Do mỗi project có thể đặt tên trường khác nhau, các hàm `productPrice()`, `productCost()`, `productStock()` được tách riêng để dễ chỉnh sửa.

## 5. Kiểm thử Postman
Import cả hai file trong `postman/`. Chọn environment `BTH6 Local`. Điền `base_auth`, `base_product`, `base_order`, `base_report` và `token`.

Các request được sắp theo luồng:
- Product – List products
- Order – Create order
- Order – Add order item
- Product – Update stock
- Order – Complete order
- Reporting – Create order report
- Reporting – Create product report
- Reporting – List/detail reports

Một số request cần ID được tạo ở request trước. Nhập ID thực tế vào biến môi trường trước khi gửi request nếu API của bạn chưa tự lưu ID bằng script.


