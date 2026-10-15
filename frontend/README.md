# Frontend — React và Vite

Frontend dùng React, Vite, React Router, Axios và Bootstrap. Đây là giao diện tiếng Việt cho website tư vấn và quản lý hồ sơ du học Hàn Quốc.

## Chạy ứng dụng

Yêu cầu Node.js tương thích với Vite 8. Từ thư mục `frontend`:

```powershell
npm install
npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Mặc định frontend gọi `http://127.0.0.1:8000/api`. Có thể tạo `.env.local` từ `.env.example` và đổi `VITE_API_BASE_URL`; biến `VITE_*` được đưa vào trình duyệt nên không đặt mật khẩu, JWT secret hoặc token trong đó.

Backend phải chạy riêng nếu muốn đăng nhập và thao tác dữ liệu thật. Frontend không tự chạy migration hoặc seed.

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
