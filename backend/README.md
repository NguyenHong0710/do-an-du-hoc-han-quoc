# Backend — Laravel REST API

## Công nghệ

- PHP 8.2+
- Laravel 12
- JWT qua `php-open-source-saver/jwt-auth`
- MariaDB/MySQL qua driver Laravel

## Cài đặt và chạy

Từ thư mục `backend`:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan jwt:secret
php artisan serve --host=127.0.0.1 --port=8000
```

Điền các biến `DB_*`, `APP_URL` và cấu hình cache/session phù hợp vào `.env` cục bộ. Không ghi giá trị bí mật vào tài liệu hoặc Git. `JWT_SECRET` chỉ tồn tại trong `.env` của môi trường chạy.

Trước khi chạy migration, phải xác định đúng database thử nghiệm hoặc môi trường được phê duyệt. Kiểm tra trước bằng:

```powershell
php artisan migrate:status
```

Không dùng `migrate:fresh`, không chạy migration trên database chính khi chưa có phê duyệt và không dùng dữ liệu production trong kiểm thử.

## API và xác thực

API có tiền tố `/api`. Đăng nhập bằng `POST /api/login`, đăng ký bằng `POST /api/register`, kiểm tra phiên bằng `GET /api/me` và đăng xuất bằng `POST /api/logout`. Request bảo vệ dùng `Authorization: Bearer <jwt>`; chi tiết xem [API xác thực](../docs/API_AUTHENTICATION.md).

Các module chính gồm hồ sơ du học, tiến độ T1/T2, giấy tờ C1/C2, nộp hồ sơ C3, đăng ký trường B1/B2 và quản trị Admin.

## Kiểm thử

```powershell
php vendor/bin/phpunit
php artisan pint --test
```

Bộ test có thể dùng SQLite trong bộ nhớ hoặc cấu hình kiểm thử riêng. Kết quả test không chứng minh migration đã chạy trên database chính.

## Bảo mật và dữ liệu

Không commit `.env`, JWT secret, password, token, backup SQL, file hồ sơ hoặc dữ liệu cá nhân. Tài khoản dùng trong kiểm thử phải là tài khoản thử nghiệm riêng và không ghi mật khẩu vào repository.
