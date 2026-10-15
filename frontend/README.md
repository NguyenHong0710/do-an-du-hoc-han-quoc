# Frontend — Stage 4A + Stage 4B + Stage 4C

React + Vite, JavaScript, React Router, Axios và Bootstrap. Thương hiệu hiển thị: **HP - Du học Hàn Quốc**; title trình duyệt: **HP | Du học Hàn Quốc**. Nội dung trang chủ là nội dung tạm cho đồ án. Logo chính thức do trung tâm cung cấp được lưu nguyên bản tại `public/hp-logo.png`, dùng trong Header (bao gồm trang đăng nhập), Footer và favicon. Có giao diện công khai, đăng ký học sinh (Stage 4B), đăng nhập, đăng xuất, bảo vệ route, khung quản trị ADMIN riêng và dashboard STAFF/STUDENT tạm; chưa có CRUD/frontend nghiệp vụ.

## Chạy ứng dụng

Yêu cầu Node.js tương thích Vite 8 (môi trường đã kiểm tra: Node 24.14.1, npm 11.11.0).

```powershell
cd D:\do_an_du_hoc_han_quoc\frontend
npm install
npm run dev -- --host 127.0.0.1 --port 5173 --strictPort
```

Mở http://127.0.0.1:5173. Các package đã được cài ở Stage 4A; `npm install` chỉ cần khi cài lại project. Nếu PowerShell chặn `npm.ps1`, dùng `npm.cmd` thay cho `npm`.

API mặc định: `http://127.0.0.1:8000/api`. Chỉ khi cần đổi địa chỉ, sao chép `.env.example` thành `.env.local`, chỉnh `VITE_API_BASE_URL`, rồi khởi động lại Vite. Biến `VITE_*` xuất hiện trong trình duyệt, không đặt mật khẩu hoặc token tại đây.

Để đăng nhập thật, cần chạy backend Laravel đã có và dùng tài khoản hiện có. Có thể mở terminal riêng tại `backend` và chạy `php artisan serve --host=127.0.0.1 --port=8000`. Không cần migrate/seed cho frontend. Đăng nhập/đăng xuất thật sẽ tạo/thu hồi JWT theo API hiện có.

## Package

- React / React DOM 19.3.0
- Vite 8.3.0; plugin React 6.1.1
- React Router DOM 7.18.4
- Axios 1.20.0
- Bootstrap 5.3.8 (CSS; menu đóng/mở do React quản lý)
- Oxlint 1.83.0 là linter đi kèm template Vite hiện tại; không có ESLint.

`package-lock.json` lưu phiên bản cài đặt. Source dùng `.js`/`.jsx`, không dùng TypeScript, Redux hoặc Tailwind. Các package `@types/react*` chỉ hỗ trợ IDE của template, không thay đổi ngôn ngữ source.

## Cấu trúc

```text
src/
  api/          client.js, session.js
  assets/       SeoulIllustration.jsx (minh họa nội bộ dùng màu từ theme.css)
  components/   Header, AuthProvider, AuthContext, AuthStatus
  layouts/      PublicLayout
  pages/        Home, Login, Register, Dashboard, Placeholder
  routes/       AppRoutes, ProtectedRoute
  App.jsx
  main.jsx
  index.css
  theme.css     CSS variables màu HP dùng chung
tests/
  mock-api.mjs  API giả lập độc lập, chỉ phục vụ kiểm tra thủ công
```

## Route

| Route | Quyền / nội dung |
| --- | --- |
| `/` | Công khai — Trang chủ |
| `/dang-ky` | Đăng ký học sinh; thành công chuyển về đăng nhập, không tự đăng nhập |
| `/dang-nhap` | Đăng nhập; tài khoản đã xác nhận được chuyển về dashboard của mình |
| `/truong-hoc`, `/dich-vu`, `/tin-tuc`, `/lien-he` | Công khai — Nội dung tạm |
| `/admin` | ADMIN — Tổng quan trong layout quản trị riêng |
| `/admin/hoc-sinh`, `/admin/nhan-vien`, `/admin/truong-chuong-trinh`, `/admin/ho-so`, `/admin/noi-dung` | ADMIN — Placeholder chức năng |
| `/staff` | STAFF — Staff Dashboard |
| `/hoc-sinh` | STUDENT — Học sinh Dashboard |
| Đường dẫn khác | Trang không tìm thấy |

## Auth

1. Gửi `POST /login` với `{ email, password }`; đọc `data.token` và `data.nguoi_dung` từ response Laravel thực tế.
2. Chỉ token được lưu vào `sessionStorage` với khóa `hp_token`. Khóa và sự kiện auth đã đổi theo HP; phiên lưu bằng khóa thương hiệu cũ cần đăng nhập lại một lần. Token tồn tại qua refresh trong cùng tab; phiên gắn với tab. Thông tin `id`, `email`, `role`, `trang_thai` nằm trong AuthContext ở bộ nhớ. Không lưu password hay response chứa thông tin dư thừa.
3. Axios tự thêm `Authorization: Bearer <token>` (trừ request đăng nhập); không dùng cookie auth, `withCredentials: false`.
4. Có token thì xác nhận bằng `GET /me` khi tải ứng dụng; cũng xác nhận lại khi điều hướng. Chờ xác nhận ban đầu trước khi hiển thị dashboard. Response 401 xóa phiên và chuyển về `/dang-nhap`. Response 401 của token cũ không được xóa token mới.
5. Nếu mạng/server lỗi khi xác nhận, giữ token và hiện màn hình thử lại trên route cần đăng nhập. Người dùng có thể chọn đăng nhập lại để xóa phiên cục bộ.
6. `ProtectedRoute` kiểm tra tài khoản đã xác nhận và role: khách về đăng nhập; sai role về dashboard đúng của tài khoản. Đây là kiểm soát giao diện; backend vẫn chịu trách nhiệm phân quyền API.
7. Đăng xuất gọi `POST /logout`, rồi xóa phiên và về đăng nhập. Nếu server không phản hồi, vẫn thoát cục bộ và thông báo chưa xác nhận việc thu hồi token trên server.

## Màu thương hiệu

Chỉnh bảng màu tại `src/theme.css`: PRIMARY #3D9BD1, PRIMARY DARK #2787BE, PRIMARY LIGHT #EAF6FC, NAVY/TEXT #344F68, WHITE #FFFFFF, BACKGROUND #F8FCFE, BORDER #DCEAF2. Xanh da trời và trắng là chủ đạo; top bar, nút chính, navigation đang chọn, link, icon, badge và điểm nhấn dùng xanh HP. Header, card, form và phần lớn nền giữ trắng; navy dùng cho chữ và chi tiết phụ. Minh họa Seoul dùng các sắc xanh sáng, không có điểm nhấn cam/vàng. Logo PNG giữ nguyên ảnh, tỷ lệ và màu gốc. Các màu trạng thái lỗi/cảnh báo mặc định do Bootstrap cung cấp.

## Kiểm tra

```powershell
npm test
npm run build
npm run lint
```

`npm test` chạy hai bài kiểm thử trình duyệt Timeline T2/T3 bằng Playwright và Microsoft Edge đã cài trên máy. Playwright nằm trong devDependencies/package-lock; dùng `npm ci` để cài dependencies. Các API được giả lập hoàn toàn, không cần Laravel hoặc database thật. Nội dung và kết quả T3 hiện hành xem [Rà soát giấy tờ và đồng bộ Timeline](../docs/API_TIEN_DO_HO_SO_T3.md); các kết quả Stage 4 bên dưới là ghi chép lịch sử.

Kết quả review tiếp nối Stage 4A (20/09/2026): `npm ls --depth=0` xác nhận dependencies đầy đủ, không cần cài lại; `npm run build` và `npm run lint` PASS. Đã kiểm tra hiển thị trang chủ, trang đăng nhập và luồng auth trên trình duyệt với API giả lập: khách vào dashboard, sai mật khẩu, đăng nhập ba role, chặn sai role, refresh xác nhận `/me`, logout, token bị vô hiệu hóa. Không dùng database trong kiểm tra này.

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

## Phạm vi bàn giao lần tiếp nối

Đã đổi thương hiệu, logo chữ, favicon, metadata và bảng màu HP; giữ nguyên logic AuthProvider, Axios và ProtectedRoute. Chỉ đổi tên khóa phiên/sự kiện trong `session.js`. Không thêm đăng ký học sinh, CRUD, hồ sơ, giấy tờ, timeline hay AI. Không sửa backend/database, không migrate/seed. Dừng tại Stage 4A.

Các file cập nhật: `index.html`, `public/favicon.svg`, `src/api/session.js`, `src/components/Header.jsx`, `src/layouts/PublicLayout.jsx`, `src/pages/Home.jsx`, `src/pages/Login.jsx`, `src/pages/Dashboard.jsx`, `src/pages/Placeholder.jsx`, `src/index.css`, `README.md`. Thêm `src/theme.css`; chuyển minh họa `src/assets/seoul.svg` thành `src/assets/SeoulIllustration.jsx` để dùng CSS variables.

### Cập nhật logo chính thức HP

Lưu nguyên ảnh người dùng gửi tại `public/hp-logo.png`; thay logo chữ ở Header, thêm logo Footer và dùng cùng ảnh làm favicon. Bỏ favicon SVG tạm. Cập nhật `src/theme.css`, `src/index.css`, `src/components/Header.jsx`, `src/layouts/PublicLayout.jsx`, `index.html` và tài liệu này. Giữ nguyên bố cục chính, chức năng, auth, API, routing, backend và database.

## Stage 4B — Đăng ký tài khoản học sinh

- Endpoint công khai: `POST /api/register`, giới hạn 5 lần/phút/IP; trả JSON thống nhất `success`, `message`, `data` (thành công) hoặc `errors` (validation).
- Body: `ho_ten`, `email`, `so_dien_thoai`, `password`, `password_confirmation`.
- Họ tên bắt buộc, tối đa 255 ký tự. Email bắt buộc, chuẩn hóa trim/chữ thường, đúng định dạng, tối đa 254 ký tự và unique.
- Điện thoại tùy chọn, chuỗi tối đa 20 ký tự, khớp schema/API học sinh hiện có; không thêm regex hoặc điều kiện unique.
- Mật khẩu ít nhất 8 ký tự, có chữ và số, tối đa 72 byte, không chứa NUL; xác nhận bắt buộc và phải khớp.
- Backend từ chối `role`, `trang_thai`, `nguoi_dung_id`, `nguoi_dung`, `id`; chỉ lấy các trường đã validate. Luôn tự gán `STUDENT` và `HOAT_DONG`, hash mật khẩu và tạo tài khoản/học sinh trong một transaction. Lỗi tạo học sinh rollback tài khoản; trùng email đồng thời được xử lý qua ràng buộc unique.
- Thành công trả HTTP 201, `data: null`; không trả mật khẩu, không cấp token. Frontend chuyển tới `/dang-nhap` và hiện thông báo thành công; học sinh tự đăng nhập sau đó.
- Không sửa migration/schema, không chạy migrate/seed, không chỉnh database thật. Không thêm nghiệp vụ ngoài đăng ký.

Backend mới: `app/Http/Controllers/DangKyController.php`, `app/Http/Requests/DangKyRequest.php`, `tests/Feature/RegistrationTest.php`. Backend cập nhật: `routes/api.php`, `app/Providers/AppServiceProvider.php`.
Frontend mới: `src/pages/Register.jsx`. Frontend cập nhật: `src/routes/AppRoutes.jsx`, `src/components/Header.jsx`, `src/pages/Login.jsx`, `README.md`.

Kiểm tra tại thư mục backend: `php vendor/bin/phpunit --filter 'RegistrationTest|AuthenticationTest'` — PASS 20 tests / 198 assertions (7 test đăng ký mới, 13 test auth cũ). Test dùng SQLite `:memory:` với schema hiện có và helper SQLite sẵn có, không kết nối MariaDB. Bao gồm đăng ký rồi đăng nhập, email trùng, confirmation sai, chặn role/trạng thái từ client, validation, rollback, rate limit. Pint các file PHP thay đổi PASS. Tại frontend: `npm run build` và `npm run lint` PASS. Đã kiểm tra hiển thị form, lỗi confirmation và liên kết đăng nhập/đăng ký trên trình duyệt; chưa kiểm thử tạo tài khoản thật qua UI/MariaDB. Mock API Stage 4A không có endpoint đăng ký; dùng backend Laravel cho luồng này.

## Stage 4C — Khung giao diện quản trị ADMIN

Khu vực `/admin` dùng `AdminLayout` riêng, không nằm trong `PublicLayout`. Sidebar gồm sáu mục có active state, logo HP gốc, liên kết về trang chủ và đăng xuất; topbar hiển thị email từ AuthContext. Tổng quan có bốn card Học sinh/Nhân viên/Hồ sơ du học/Trường, chỉ hiển thị `--` và “Chưa có dữ liệu thống kê”, không có số liệu giả hay API thống kê.

Các route: `/admin`, `/admin/hoc-sinh`, `/admin/nhan-vien`, `/admin/truong-chuong-trinh`, `/admin/ho-so`, `/admin/noi-dung`. Toàn bộ nhóm route (kể cả đường dẫn Admin không tồn tại) được bọc bằng `ProtectedRoute role="ADMIN"` hiện có. Khách về đăng nhập; STAFF/STUDENT về dashboard đúng role. Trang chưa có chức năng hiển thị “Chức năng đang được hoàn thiện.”; không có CRUD.

Desktop dùng sidebar bên trái; dưới 768px có nút mở/đóng menu. CSS riêng được giới hạn bằng class `admin-*`, dùng màu từ `theme.css`. Icon SVG nhỏ được định nghĩa nội bộ, không cài thư viện.

File mới: `src/layouts/AdminLayout.jsx`, `src/layouts/admin.css`, `src/components/AdminIcon.jsx`, `src/pages/admin/AdminOverview.jsx`, `src/pages/admin/AdminPlaceholder.jsx`, `src/routes/adminSections.js`. File sửa: `src/routes/AppRoutes.jsx`, `README.md`.

Kiểm tra trình duyệt với mock API sẵn có: khách bị chuyển về đăng nhập; ADMIN vào Tổng quan, sáu mục sidebar đúng URL/heading/active state; refresh ở Tổng quan và route con vẫn khôi phục phiên; đăng xuất về đăng nhập. STUDENT bị chặn ở toàn bộ sáu route và đường dẫn Admin không tồn tại; STAFF vẫn về `/staff` và bị chặn ở route Admin. Giao diện đã kiểm tra ở laptop và màn hình 390px; menu nhỏ mở/đóng, tự đóng khi chọn mục và không tràn ngang. Kiểm thử không kết nối database thật. Build và lint PASS, không thêm automated test.

Giữ nguyên AuthProvider, Axios/Bearer token, login/register/logout hiện có và ProtectedRoute. Không sửa backend/database/migration/seeder. Dừng tại Stage 4C.
