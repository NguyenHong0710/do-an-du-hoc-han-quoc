# Website tư vấn và quản lý hồ sơ du học Hàn Quốc

Repository gồm backend Laravel REST API, frontend React/Vite và tài liệu đồ án.

## Thư mục

- `backend/`: Laravel 12, JWT, API nghiệp vụ và kiểm thử backend.
- `frontend/`: React/Vite, giao diện Guest/Admin/Staff/Student.
- `docs/`: tổng quan, nghiệp vụ, database, API, cài đặt và phân quyền.

## Chạy nhanh trong môi trường thử nghiệm

1. Cấu hình backend theo [backend/README.md](backend/README.md).
2. Cấu hình frontend theo [frontend/README.md](frontend/README.md).
3. Kiểm tra `php artisan migrate:status` trước khi đụng tới database.
4. Chỉ chạy migration trên database thử nghiệm hoặc môi trường đã được phê duyệt.

## Tài liệu chính

- [Tổng quan đề tài](docs/TONG_QUAN_DE_TAI.md)
- [Chức năng và trạng thái](docs/CHUC_NANG_HE_THONG.md)
- [Quy tắc nghiệp vụ](docs/QUY_TAC_NGHIEP_VU.md)
- [Thiết kế cơ sở dữ liệu](docs/THIET_KE_CO_SO_DU_LIEU.md)
- [ERD](docs/ERD.md)
- [API xác thực JWT](docs/API_AUTHENTICATION.md)
- [Phân quyền](docs/PHAN_QUYEN.md)

## Bảo mật

Không commit `.env`, mật khẩu, JWT secret, token, backup SQL, file upload hoặc dữ liệu cá nhân. Tài liệu chỉ dùng giá trị minh họa.

Các chức năng AI, chấm điểm tự động, matching và gợi ý trường tự động chưa triển khai trong phạm vi hiện tại.
