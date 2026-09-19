# Frontend — Stage 4A

React + Vite, JavaScript, React Router, Axios và Bootstrap. Thương hiệu HANUL và nội dung trang chủ là nội dung tạm cho đồ án. Chỉ có giao diện công khai, đăng nhập, đăng xuất, bảo vệ route và ba dashboard tạm; chưa có CRUD/frontend nghiệp vụ.

## Chạy ứng dụng

Yêu cầu Node.js tương thích Vite 8 (môi trường đã kiểm tra: Node 24.14.1, npm 11.11.0).

```powershell
cd D:\do_an_du_hoc_han_quoc\frontend
npm install
npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Mở http://127.0.0.1:5173. Các package đã được cài ở Stage 4A; `npm install` chỉ cần khi cài lại project. Nếu PowerShell chặn `npm.ps1`, dùng `npm.cmd` thay cho `npm`.

API mặc định: `http://127.0.0.1:8000/api`. Chỉ khi cần đổi địa chỉ, sao chép `.env.example` thành `.env.local`, chỉnh `VITE_API_BASE_URL`, rồi khởi động lại Vite. Biến `VITE_*` xuất hiện trong trình duyệt, không đặt mật khẩu hoặc token tại đây.

Để đăng nhập thật, cần chạy backend Laravel đã có và dùng tài khoản hiện có. Có thể mở terminal riêng tại `backend` và chạy `php artisan serve --host=127.0.0.1 --port=8000`. Không cần migrate/seed cho frontend. Đăng nhập/đăng xuất thật sẽ tạo/thu hồi Sanctum token theo API hiện có.

## Package

- React / React DOM 19.2.8
- Vite 8.3.0; plugin React 6.1.1
- React Router DOM 7.18.4
- Axios 1.20.0
- Bootstrap 5.3.8 (CSS; menu đóng/mở do React quản lý)
- Oxlint 1.81.0 là linter đi kèm template Vite hiện tại; không có ESLint.

`package-lock.json` lưu phiên bản cài đặt. Source dùng `.js`/`.jsx`, không dùng TypeScript, Redux hoặc Tailwind. Các package `@types/react*` chỉ hỗ trợ IDE của template, không thay đổi ngôn ngữ source.

## Cấu trúc

```text
src/
  api/          client.js, session.js
  assets/       seoul.svg (minh họa nội bộ)
  components/   Header, AuthProvider, AuthContext, AuthStatus
  layouts/      PublicLayout
  pages/        Home, Login, Dashboard, Placeholder
  routes/       AppRoutes, ProtectedRoute
  App.jsx
  main.jsx
  index.css
tests/
  mock-api.mjs  API giả lập độc lập, chỉ phục vụ kiểm tra thủ công
```

## Route

| Route | Quyền / nội dung |
| --- | --- |
| `/` | Công khai — Trang chủ |
| `/dang-nhap` | Đăng nhập; tài khoản đã xác nhận được chuyển về dashboard của mình |
| `/truong-hoc`, `/dich-vu`, `/tin-tuc`, `/lien-he` | Công khai — Nội dung tạm |
| `/admin` | ADMIN — Admin Dashboard |
| `/staff` | STAFF — Staff Dashboard |
| `/hoc-sinh` | STUDENT — Học sinh Dashboard |
| Đường dẫn khác | Trang không tìm thấy |

## Auth

1. Gửi `POST /login` với `{ email, password }`; đọc `data.token` và `data.nguoi_dung` từ response Laravel thực tế.
2. Chỉ token được lưu vào `sessionStorage` với khóa `hanul_token`. Token tồn tại qua refresh trong cùng tab; phiên gắn với tab. Thông tin `id`, `email`, `role`, `trang_thai` nằm trong AuthContext ở bộ nhớ. Không lưu password hay response chứa thông tin dư thừa.
3. Axios tự thêm `Authorization: Bearer <token>` (trừ request đăng nhập); không dùng cookie auth, `withCredentials: false`.
4. Có token thì xác nhận bằng `GET /me` khi tải ứng dụng; cũng xác nhận lại khi điều hướng. Chờ xác nhận ban đầu trước khi hiển thị dashboard. Response 401 xóa phiên và chuyển về `/dang-nhap`. Response 401 của token cũ không được xóa token mới.
5. Nếu mạng/server lỗi khi xác nhận, giữ token và hiện màn hình thử lại trên route cần đăng nhập. Người dùng có thể chọn đăng nhập lại để xóa phiên cục bộ.
6. `ProtectedRoute` kiểm tra tài khoản đã xác nhận và role: khách về đăng nhập; sai role về dashboard đúng của tài khoản. Đây là kiểm soát giao diện; backend vẫn chịu trách nhiệm phân quyền API.
7. Đăng xuất gọi `POST /logout`, rồi xóa phiên và về đăng nhập. Nếu server không phản hồi, vẫn thoát cục bộ và thông báo chưa xác nhận việc thu hồi token trên server.

## Kiểm tra

```powershell
npm run build
npm run lint
```

Kết quả Stage 4A: build và Oxlint PASS. Đã kiểm tra hiển thị trang chủ, trang đăng nhập và luồng auth trên trình duyệt với API giả lập: khách vào dashboard, sai mật khẩu, đăng nhập ba role, chặn sai role, refresh xác nhận `/me`, logout, token bị vô hiệu hóa. Không dùng database trong kiểm tra này.

**Giới hạn xác minh:** backend `127.0.0.1:8000` không chạy ở thời điểm kiểm tra. Chưa kiểm tra đăng nhập thật end-to-end với Laravel; không phát sinh token thật trong MariaDB. Backend không sửa, không chạy migrate/seed. CORS mặc định của Laravel đã được review và không cần sửa cho Bearer Token.

### Chạy lại kiểm tra bằng API giả lập (tùy chọn)

Terminal 1, tại `frontend`:

```powershell
node tests/mock-api.mjs
```

Terminal 2, tại `frontend`:

```powershell
$env:VITE_API_BASE_URL = 'http://127.0.0.1:8001/api'
npm run dev -- --host 127.0.0.1 --port 5174 --strictPort
```

Mở http://127.0.0.1:5174. Tài khoản giả: `admin@example.test`, `staff@example.test`, `student@example.test`; mật khẩu chung `Demo@123456`. Chỉ dùng với mock API, không phải tài khoản Laravel. Để mô phỏng hết phiên, gọi `POST http://127.0.0.1:8001/test/expire`, sau đó refresh trang. Fixture không được import vào ứng dụng, không có trong build sản phẩm, chỉ nghe tại loopback và giữ dữ liệu trong RAM.

Sau khi kiểm tra, dừng hai tiến trình bằng Ctrl+C. Đóng terminal QA hoặc xóa biến bằng `Remove-Item Env:VITE_API_BASE_URL` trước khi chạy lại frontend với Laravel thật. Không lưu địa chỉ mock trong `.env`.

Khi triển khai bản build, web server cần fallback các route frontend về `index.html` để refresh URL con hoạt động.
