
# BTH6 – Kết nối quy trình và kiểm thử các dịch vụ

Bộ tài liệu này triển khai phần tích hợp BTH6 theo mô hình các service độc lập. Không thay thế mã nguồn TH2–TH5.

## 1. Cấu trúc

- `src/checkout.php`: chạy thử quy trình mua hàng bằng PHP cURL.
- `postman/BTH6_Integration.postman_collection.json`: collection kiểm thử từng API.
- `postman/BTH6_Environment.postman_environment.json`: biến môi trường mẫu.
- `.env.example`: cấu hình URL/token cho script PHP.

## 2. Port mặc định

Các port dưới đây được đặt theo thứ tự service đang sử dụng trong kế hoạch:
- TH2 Authentication: `8000`
- TH3 Product: `8001`
- TH4 Order: `8002`
- TH5 Reporting: `8003`

Nếu project thực tế đang dùng port khác, sửa biến trong Postman Environment hoặc `.env`.

## 3. Cấu hình

1. Cài PHP có extension `curl`.
2. Sao chép `.env.example` thành `.env`.
3. Điền `JWT_TOKEN` bằng token lấy từ TH2.
4. Kiểm tra endpoint thực tế của từng service. Bộ bài mẫu dùng các đường dẫn theo đề BTH6:
   - Product: `GET /products`, `PUT /products/{id}`
   - Order: `POST /orders`, `POST /order_items`, `PUT /orders/{id}`
   - Reporting: `POST /reports/orders`, `POST /reports/products`
5. Điều chỉnh payload trong `src/checkout.php` nếu tên trường hoặc cấu trúc JSON của TH3–TH5 khác.

## 4. Chạy quy trình mẫu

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

**Lưu ý:** Script cần `JWT_TOKEN` hợp lệ. Nó không tự đăng nhập vì endpoint đăng nhập và định dạng token của TH2 phụ thuộc phần triển khai TH2 cụ thể. Hãy chạy thử với một sản phẩm và số lượng nhỏ trên dữ liệu kiểm thử.

## 5. Dữ liệu đầu vào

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

## 6. Kiểm thử Postman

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

## 7. Những điểm cần đối chiếu với source TH2–TH5

Đề bài chỉ quy định đường dẫn và một phần tham số. Vì không có source TH2–TH5 trong gói này, cần đối chiếu:
- Endpoint đăng nhập TH2 và tên header JWT.
- Cấu trúc response danh sách sản phẩm, giá, giá vốn, tồn kho.
- Cấu trúc request/response tạo đơn hàng và thêm order item.
- Quy tắc cập nhật tồn kho (đặt `stock_quantity` hay gửi số lượng mới).
- Cấu trúc dữ liệu mà TH5 nhận tại `POST /reports/orders` và `POST /reports/products`.

Không tự động chạy lại một đơn hàng đã hoàn tất: script tạo đơn mới và trừ tồn kho thật trên service đang trỏ tới.
