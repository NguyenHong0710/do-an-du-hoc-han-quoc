# Xác thực JWT

Đã chuyển toàn bộ API từ Sanctum sang `php-open-source-saver/jwt-auth` v2.8.3
(Composer constraint `~2.8.3`). Phiên bản này hỗ trợ PHP 8.2 và Laravel 12:
https://github.com/PHP-Open-Source-Saver/jwt-auth/blob/v2.8.3/composer.json
Package thực hiện ký, kiểm tra chữ ký, hạn dùng và blacklist; ứng dụng không tự xây thuật toán JWT.

## Cấu hình và chạy

- Model xác thực vẫn là `NguoiDung`, bảng `nguoi_dung`. Tên provider `users`
  trong `config/auth.php` chỉ là tên cấu hình, không phải bảng database.
- PHP cần extension Sodium. Máy hiện tại đã bật `extension=sodium` trong
  `C:\xampp\php\php.ini`. Khởi động lại Apache hoặc tiến trình `artisan serve` đang chạy.
- `.env` hiện tại đã được tạo `JWT_SECRET` bằng `php artisan jwt:secret --always-no`.
  Không đưa giá trị này lên Git. Với máy mới: `composer install`, cấu hình `.env`,
  rồi chạy `php artisan jwt:secret --always-no` một lần.
- `JWT_TTL=1440`: token có hạn 24 giờ, giữ thời hạn của hệ thống trước đó.
  Token hết hạn cần đăng nhập lại; không thêm API refresh vào phạm vi này.
- `JWT_CACHE_STORE=jwt`: cache file riêng tại `storage/framework/cache/jwt`.
  Thư mục phải ghi được và được giữ lại giữa các request/lần khởi động server.
  Không dùng cache `array` cho môi trường chạy thật. Nếu sau này chạy nhiều server,
  phải cấu hình cache dùng chung như Redis cho tất cả server.
- Không xóa riêng các bản ghi blacklist khi token còn hạn. Xóa toàn bộ cache JWT
  sẽ khiến các phiên cũ không còn khớp phiên bản phiên và phải đăng nhập lại.
- Không cần chạy migration hoặc seeder cho chuyển đổi này.

## Luồng xử lý

1. `POST /api/register` giữ nguyên: tạo tài khoản STUDENT và hồ sơ học sinh như trước,
   không tự đăng nhập, không trả token.
2. `POST /api/login` chuẩn hóa/validate đầu vào, kiểm tra email và mật khẩu đã hash.
   Sai thông tin trả 401; tài khoản không `HOAT_DONG` trả 403 như API cũ.
3. Guard `api` ký JWT HS256. Phản hồi giữ `data.token`, `data.token_type=Bearer`,
   `data.nguoi_dung` gồm `id`, `email`, `role`, `trang_thai`; không trả mật khẩu.
   JWT chứa định danh và claim `phien`, không lấy role từ JWT để phân quyền.
4. Frontend giữ `sessionStorage.hp_token`, Axios gửi `Authorization: Bearer <JWT>`.
   Không đổi AuthProvider, ProtectedRoute, đường dẫn chuyển trang hoặc layout Admin.
5. `auth:api` xác minh JWT, chữ ký, hạn dùng, blacklist và lấy `NguoiDung` từ database.
   Chỉ nhận token trong Authorization; query string, body, cookie/session không thay thế được.
6. `jwt.hoat_dong` kiểm tra trạng thái tài khoản hiện tại và phiên bản phiên.
   Token thiếu/sai/hết hạn/đã thu hồi hoặc tài khoản khóa trả 401.
7. `vai_tro` tiếp tục dùng `KiemTraVaiTro`, kiểm tra role hiện tại từ database.
   Đã xác thực nhưng sai role trả 403. `/api/me` trả tài khoản của request.
8. `POST /api/logout` gọi logout của guard JWT: đưa `jti` của token hiện tại vào blacklist,
   hiệu lực ngay, giữ đến hết hạn token. Token của phiên đăng nhập khác vẫn dùng được.
9. Admin khóa STAFF: lưu `BI_KHOA` như trước và đổi phiên bản phiên trong cache.
   Tất cả JWT đã cấp cho STAFF đó mất hiệu lực; mở khóa không khôi phục token cũ.
   Đăng nhập lại sau mở khóa sẽ nhận JWT với phiên bản mới. Tài khoản khác không bị ảnh hưởng.

## File thay đổi

Thêm:
- `app/Http/Middleware/KiemTraPhienJwt.php`
- `app/Support/PhienJwt.php`
- `config/jwt.php`
- `JWT.md`

Sửa:
- `composer.json`, `composer.lock`, `.env.example`
- `app/Models/NguoiDung.php`
- `app/Http/Controllers/AuthController.php`
- `app/Http/Controllers/Admin/NhanVienController.php` (chỉ logic thu hồi phiên khi khóa)
- `app/Http/Middleware/KiemTraVaiTro.php`
- `app/Providers/AppServiceProvider.php`
- `bootstrap/app.php`, `bootstrap/providers.php` (file providers chỉ chuẩn hóa import theo Pint)
- `config/auth.php`, `config/cache.php`, `routes/api.php`
- `tests/TestCase.php`
- `tests/Feature/AuthenticationTest.php`
- `tests/Feature/KiemTraVaiTroTest.php`
- `tests/Feature/AdminNhanVienTest.php`
- `tests/Feature/RegistrationTest.php`
- `tests/Feature/HocSinhTest.php`
- `tests/Feature/TruongChuongTrinhTest.php`
- `../frontend/README.md` (chỉ thay tên cơ chế token trong tài liệu)

Xóa: `config/sanctum.php`; gỡ dependency `laravel/sanctum` bằng Composer.
Tệp cục bộ ngoài Git: `.env` thêm JWT secret; cache package/autoload đã được tạo lại.
Ngoài dự án: bật extension Sodium trong `C:\xampp\php\php.ini`.

## Kiểm chứng và dữ liệu

- `php artisan test`: 71 test đạt, 898 assertions. Test dùng SQLite `:memory:` và
  cache `array`; không kết nối MySQL hiện tại, không dùng seeder.
- Bao gồm đăng nhập ba role, mật khẩu sai, tài khoản khóa, đăng ký STUDENT,
  `/me`, thiếu token, token sai chữ ký/hết hạn, logout, quyền ADMIN/STAFF/STUDENT,
  khóa nhiều phiên STAFF và đăng nhập lại sau mở khóa.
- `php vendor/bin/pint --test`: đạt.
- `composer validate --no-check-publish`: đạt.
- `composer install --no-interaction --no-scripts` và `composer check-platform-reqs --no-dev`: đạt.
- Frontend: `npm run lint` và `npm run build`: đạt.
- Các route đã kiểm tra bằng `php artisan route:list --path=api -v`.
- Mã frontend không thay đổi; checklist giao diện dưới đây cần người dùng kiểm tra thực tế.
- Không thay đổi schema hoặc dữ liệu MySQL, không tạo bảng `users`, không chạy migration,
  `migrate:fresh`, `db:wipe` hay seeder. Không commit hoặc push.
- Không còn import/config/guard/API Sanctum đang sử dụng. Chỉ giữ migration lịch sử
  `database/migrations/2026_09_19_000004_create_personal_access_tokens_table.php`
  và tài liệu migration cũ. Bảng `personal_access_tokens` và dữ liệu cũ được giữ nguyên,
  không còn dùng để xác thực. Chưa tạo migration xóa bảng.

## Tự kiểm tra giao diện

1. Khởi động lại backend/Apache để nhận cấu hình PHP mới, chạy frontend như trước.
2. Phiên Sanctum cũ sẽ bị 401 và yêu cầu đăng nhập lại một lần.
3. Đăng ký STUDENT, đăng nhập và kiểm tra chuyển tới `/hoc-sinh`.
4. Đăng nhập ADMIN, STAFF và kiểm tra lần lượt `/admin`, `/staff`.
5. Refresh trang: `/api/me` trả tài khoản đúng; thử truy cập đường dẫn role khác
   để xác nhận ProtectedRoute chuyển về trang của role hiện tại.
6. Trong DevTools Network, kiểm tra Bearer JWT, response không có password;
   API quản trị trả 403 với role không được phép.
7. Đăng xuất rồi truy cập trang bảo vệ: phải về đăng nhập. Gửi lại JWT cũ tới `/api/me`: 401.
8. Dùng hai trình duyệt/phiên STAFF, khóa STAFF từ ADMIN: cả hai phiên bị 401 ở
   request tiếp theo. Mở khóa: token cũ vẫn 401, đăng nhập mới hoạt động.
9. Thử sai mật khẩu và tài khoản đang khóa; kiểm tra thông báo hiện có.
