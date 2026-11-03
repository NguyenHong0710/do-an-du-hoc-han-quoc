# Frontend — React và Vite

Frontend dùng React, Vite, React Router, Axios và Bootstrap. Đây là giao diện tiếng Việt cho website tư vấn và quản lý hồ sơ du học Hàn Quốc.

## Chạy hằng ngày: hai cửa sổ PowerShell

PowerShell 1 — tự chạy Backend Laravel:

```powershell
cd D:\do_an_du_hoc_han_quoc\backend
php artisan serve --host=127.0.0.1 --port=8000
```

PowerShell 2 — tự chạy Frontend:

```powershell
cd D:\do_an_du_hoc_han_quoc\frontend
npm run dev
```

Mở **http://127.0.0.1:5173**. `npm run dev` khởi động Vite và ngrok ẩn; không mở cửa sổ PowerShell thứ ba, không đăng ký chạy cùng Windows. Không cần cài thêm gói npm. Dùng Node.js/ngrok đang cài và thông tin đăng nhập ngrok hiện có.

Luồng kết nối: `ngrok → http://127.0.0.1:5173 (Vite) → /api và /storage → http://127.0.0.1:8000 (Laravel)`.

Webhook giữ nguyên **https://online-preface-unbridle.ngrok-free.dev/api/webhooks/sepay**. Theo giới hạn Apache HP trước đây, hostname công khai chỉ được truy cập đúng đường webhook qua HTTPS; trang web và API khác sử dụng địa chỉ local. Giữ nguyên HMAC và cấu hình SePay Live. Không dùng tùy chọn ngrok rewrite Host.

Nhấn `Ctrl+C` ở Frontend để đóng Vite và ngrok do phiên đó tạo; nếu PowerShell hỏi `Terminate batch job (Y/N)?`, chọn `Y`. Bộ giám sát ẩn cũng dọn ngrok nếu tiến trình Frontend bị đóng đột ngột. Backend do bạn chạy riêng không bị dừng. Nếu ngrok đúng tên miền/cổng đã chạy từ trước, phiên dùng lại và không dừng nó khi thoát. Nếu thấy agent khác hoặc không xác minh được, chương trình báo lỗi và giữ nguyên agent đó.

## Nếu cổng 5173 đang bận

Vite dùng `strictPort: true`, không tự nhảy cổng. Chương trình báo lỗi trước khi mở ngrok và không tự dừng Apache hoặc ứng dụng khác. Không chạy đồng thời với `Start-HP.vbs`: launcher cũ dùng Apache HP riêng phục vụ `frontend/dist` tại chính cổng 5173. Hãy dừng phiên cũ bằng cách quản lý tiến trình của bạn trước khi dùng hai PowerShell trên. Apache XAMPP tại 8080/443 không cần dừng hoặc đổi cấu hình.

`Start-HP.vbs` vẫn giữ nguyên như phương án cũ và không tự mở ngrok. Xem lịch sử tại [báo cáo Apache HP](../docs/HP_WEBSITE_5173_2026_11_03.md).

Frontend mặc định gọi `/api`. Backend và database cần sẵn sàng để thao tác nghiệp vụ; launcher không tự mở Backend, chạy migration, seed hoặc sửa dữ liệu. Không đặt token hay thông tin ngân hàng trong biến `VITE_*`.

## Route chính

| Route | Quyền/nội dung |
| --- | --- |
| `/` | Trang chủ công khai |
| `/truong-hoc` | Danh sách trường công khai |
| `/dang-nhap`, `/dang-ky` | Đăng nhập/đăng ký |
| `/admin/*` | Khu vực Admin |
| `/staff/*` | Khu vực Staff |
| `/hoc-sinh/*` | Khu vực Student |

Các trang dịch vụ, tin tức, liên hệ và giới thiệu còn có phần placeholder/nội dung tạm. Không mô tả chúng là CMS hoàn chỉnh.

## Xác thực

Frontend lưu JWT trong `sessionStorage` với khóa `hp_token`. Axios tự thêm `Authorization: Bearer <jwt>`; `AuthProvider` gọi `GET /api/me` khi khôi phục phiên. `ProtectedRoute` kiểm tra role để điều hướng giao diện, còn backend vẫn là nơi quyết định quyền thật.

Không dùng cookie auth hoặc Sanctum. Không lưu password, JWT secret hay dữ liệu cá nhân trong frontend source.

## Chức năng hiện có

- Admin: quản lý học sinh, nhân viên, hồ sơ, trường, chương trình, khu vực, ngành và banner.
- Staff/Student: tiến độ, giấy tờ, đăng ký trường và các thao tác được cấp quyền.
- T1/T2/T3: xem tiến độ, cập nhật/lịch sử, rà soát giấy tờ và xác nhận nộp.
- Ưu tiên 1: hiển thị xung đột cập nhật và tải lại ghi chú sau xác nhận T3.

AI, chấm điểm, matching và gợi ý trường tự động chưa được triển khai.

## Kiểm tra

```powershell
npm run lint
npm run build
npm test
```

Kiểm thử trình duyệt có thể dùng mock API hoặc backend thử nghiệm riêng tùy bài kiểm tra. Cần ghi rõ môi trường trong báo cáo; test mock không chứng minh trạng thái database chính.

## Lịch sử

README cũ ghi nhận các mốc Stage 4A–4C và quá trình xây dựng giao diện. Các mốc đó được giữ trong lịch sử Git; mô tả chức năng hiện tại phải căn cứ vào route và source đang có.
