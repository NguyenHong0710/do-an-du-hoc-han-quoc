# Migration — trạng thái sau Bước 2C (05/10/2026)

Schema hiện tại: **21 bảng nghiệp vụ, 225 cột, 29 FK**. Các thống kê Stage 3C bên dưới là báo cáo lịch sử của bộ migration ban đầu, không phải schema hiện tại.

Ba migration mới, giữ nguyên mọi migration đã chạy trước đó:

1. `2026_10_05_000001_expand_chuong_trinh_nganh_and_hoc_phi.php`: kiểm tra trùng kỳ/D4 có ngành; tạo pivot 3 cột, hai FK RESTRICT, unique cặp, không timestamps; thêm hai mức học phí và backfill từ cột cũ.
2. `2026_10_05_000002_contract_chuong_trinh_nganh_and_hoc_phi.php`: kiểm tra đầy đủ backfill, thay unique bằng trường/hệ/năm/tháng, bỏ cột ngành/học phí cũ và thay CHECK học phí. GPA giữ nguyên.
3. `2026_10_05_000003_add_specific_he_du_hoc.php`: thêm D2-1/Cao đẳng, D2-2/Đại học, D2-3/Thạc sĩ; ngừng D2 cũ, không đổi các tham chiếu hiện tại.

Đã chạy `php artisan migrate`: cả ba DONE, batch 5; `migrate:status` đều Ran. Trước migration không có trùng unique mới. Sau migration giữ 4 chương trình và ID, 2 liên kết ngành; học phí hai mức bằng giá trị cũ, tiền tệ/chu kỳ giữ nguyên. Dữ liệu trường/khu vực/học sinh/hồ sơ và danh mục ngành không thay đổi.

**Vận hành/rollback:** dừng các luồng ghi chương trình/danh mục trong toàn bộ expand → contract → catalog. MariaDB DDL có implicit commit, không giả định transaction có thể hoàn tác DDL. Đã lưu snapshot dữ liệu/schema liên quan ngoài repository trước lần chạy development. Nếu DDL lỗi giữa chừng, kiểm tra schema và migration status rồi phục hồi/tiếp tục có kiểm soát; không chạy lại mù quáng hoặc dùng fresh/reset.

Rollback contract từ chối trước DDL nếu có nhiều ngành, học phí khác hai đầu hoặc chỉ một đầu. Rollback expand chỉ xóa pivot/cột mới khi khớp hoàn toàn cấu trúc cũ. Rollback danh mục từ chối khi hệ mới có tham chiếu hoặc đã bị sửa. Không tự chọn một ngành, không đổi khoảng thành một số, không xóa dữ liệu để ép rollback. Chưa chạy rollback DDL trên development; đã test các guard bằng SQLite trong bộ nhớ.

Không sửa/chạy Seeder. Seeder chương trình DEMO cũ thuộc schema trước 2C, không dùng để nhập chương trình sau chuyển đổi. Nhập dữ liệu qua API đã cập nhật; việc cập nhật Seeder không thuộc lượt này.

---

## Báo cáo lịch sử STAGE 3C — trước các migration bổ sung

Đồ án: **XÂY DỰNG WEBSITE TƯ VẤN VÀ QUẢN LÝ HỒ SƠ DU HỌC HÀN QUỐC**.

Kết quả cập nhật ngày 19/09/2026: **20 migration nghiệp vụ, 20 bảng, 222 cột, 28 foreign key nghiệp vụ**, cộng **3 migration kỹ thuật tạo 6 bảng Laravel**. Tổng 23 tệp PHP, 26 bảng được khai báo, 258 cột (222 nghiệp vụ + 36 kỹ thuật). Mọi migration có up() và down(). Chỉ tạo/review tệp; chưa thực thi SQL trên database. Không chạy artisan migrate, migrate:fresh, migrate:reset hoặc rollback thật.

**Quyết định tên cuối cùng:** giữ `nguoi_dung`, không tạo `users`. Bảng/cột nghiệp vụ dùng tiếng Việt không dấu, snake_case; không có tên nghiệp vụ thêm hậu tố số nhiều tiếng Anh. FK khai báo đích tường minh, giữ `nguoi_dung_id` và các tên theo vai trò trong từ điển. Role vẫn ADMIN/STAFF/STUDENT.

## 1. Nguồn schema và kết quả đối chiếu

- [THIET_KE_CO_SO_DU_LIEU.md](../../../docs/THIET_KE_CO_SO_DU_LIEU.md): nguồn cho tên, thứ tự cột, kiểu/độ dài/precision, nullable, default, ENUM, PK/FK, UNIQUE, index và CHECK.
- [ERD.md](../../../docs/ERD.md): khớp 20 thực thể, 222 thuộc tính, 28 quan hệ; PK/FK/UNIQUE, nullable và cardinality thống nhất với từ điển.
- [QUY_TAC_NGHIEP_VU.md](../../../docs/QUY_TAC_NGHIEP_VU.md): đối chiếu role, nhiều hồ sơ/học sinh, chương trình theo kỳ, giấy tờ, timeline tính động và quản trị nội dung. Quy tắc liên bảng/quyền xử lý được dành cho backend ở stage sau, không thêm trigger hay cột tính toán.
- [QUY_UOC_DAT_TEN.md](../../../docs/QUY_UOC_DAT_TEN.md): chốt tên bảng tài khoản nguoi_dung và đủ 20 tên nghiệp vụ, không plural tiếng Anh; bảng/cột kỹ thuật giữ tên Laravel.

Bốn tài liệu và README này đã đồng bộ quyết định tên cuối cùng, sáu bảng kỹ thuật và ngoại lệ MariaDB được chấp thuận: không CHECK chống giai đoạn tự làm cha tại DB, chuyển quy tắc sang validation/business rule Laravel ở stage sau. Ngoại lệ được ghi ở mục 5, trực tiếp trong migration giai_doan_ho_so và tài liệu; giữ nguyên 20 bảng / 222 cột / 28 FK nghiệp vụ.

## 2. Danh sách và thứ tự migration

Tên tệp quyết định thứ tự: tiền tố 2026_09_18_000001 đến 2026_09_18_000020. Danh mục nguyện vọng phải có trước hoc_sinh; các bảng cha khác có trước bảng con; self-FK của giai_doan_ho_so được tạo trong migration của chính bảng.

| Thứ tự | Bảng / tệp migration | Số cột | Số FK |
| --- | --- | ---: | ---: |
| 1 | [nguoi_dung](2026_09_18_000001_create_nguoi_dung_table.php) | 7 | 0 |
| 2 | [khu_vuc](2026_09_18_000002_create_khu_vuc_table.php) | 6 | 0 |
| 3 | [he_du_hoc](2026_09_18_000003_create_he_du_hoc_table.php) | 7 | 0 |
| 4 | [nganh_hoc](2026_09_18_000004_create_nganh_hoc_table.php) | 7 | 0 |
| 5 | [nhan_vien](2026_09_18_000005_create_nhan_vien_table.php) | 10 | 1 |
| 6 | [hoc_sinh](2026_09_18_000006_create_hoc_sinh_table.php) | 24 | 4 |
| 7 | [truong](2026_09_18_000007_create_truong_table.php) | 13 | 1 |
| 8 | [chuong_trinh_truong](2026_09_18_000008_create_chuong_trinh_truong_table.php) | 28 | 3 |
| 9 | [ho_so_du_hoc](2026_09_18_000009_create_ho_so_du_hoc_table.php) | 12 | 4 |
| 10 | [loai_giay_to](2026_09_18_000010_create_loai_giay_to_table.php) | 8 | 0 |
| 11 | [giai_doan_ho_so](2026_09_18_000011_create_giai_doan_ho_so_table.php) | 10 | 1 |
| 12 | [giay_to_ho_so](2026_09_18_000012_create_giay_to_ho_so_table.php) | 12 | 3 |
| 13 | [tien_do_ho_so](2026_09_18_000013_create_tien_do_ho_so_table.php) | 11 | 3 |
| 14 | [ghi_chu_ho_so](2026_09_18_000014_create_ghi_chu_ho_so_table.php) | 7 | 2 |
| 15 | [yeu_cau_tu_van](2026_09_18_000015_create_yeu_cau_tu_van_table.php) | 12 | 2 |
| 16 | [thong_bao](2026_09_18_000016_create_thong_bao_table.php) | 8 | 2 |
| 17 | [danh_muc_tin](2026_09_18_000017_create_danh_muc_tin_table.php) | 7 | 0 |
| 18 | [tin_tuc](2026_09_18_000018_create_tin_tuc_table.php) | 12 | 2 |
| 19 | [dich_vu](2026_09_18_000019_create_dich_vu_table.php) | 10 | 0 |
| 20 | [banner](2026_09_18_000020_create_banner_table.php) | 11 | 0 |
| **Tổng** | **20 migration / 20 bảng** | **222** | **28** |

Số cột nghiệp vụ bao gồm 20 id và 40 created_at/updated_at. Không tính sáu bảng kỹ thuật ở mục 4 hoặc bảng migrations mà Laravel sẽ tự quản lý khi được phép migrate sau này. Không có users, password_reset_tokens, personal_access_tokens hoặc bảng nghiệp vụ thứ 21 trong bộ migration.

## 3. PK, UNIQUE, index và khóa ngoại

- 20 PK: id BIGINT UNSIGNED AUTO_INCREMENT; tất cả FK là BIGINT UNSIGNED cùng kiểu khóa đích.
- **22 UNIQUE** ngoài PK và **31 index thường**. Chỉ tạo UNIQUE/index đã nêu trong từ điển và index hỗ trợ FK theo quy ước chung. Không tạo index đơn dư nếu tiền tố trái của UNIQUE/index ghép đã hỗ trợ FK.
- Khai báo UNIQUE/index trước FK để tránh tạo index hỗ trợ tạm rồi trùng lặp. Các tên index/FK/CHECK đã kiểm tra không vượt 64 ký tự; tên FK không trùng giữa các bảng.
- Email nguoi_dung duy nhất. nguoi_dung_id ở hoc_sinh và nhan_vien duy nhất; cccd nullable và duy nhất khi có. Không UNIQUE số điện thoại.
- ho_so_du_hoc.hoc_sinh_id **không UNIQUE**; cũng không UNIQUE cặp học sinh–chương trình. Một học sinh có thể có nhiều hồ sơ.
- Chương trình U1: (truong_id, he_du_hoc_id, nganh_hoc_id, nam_tuyen_sinh, thang_nhap_hoc).
- Giấy tờ U1: (ho_so_du_hoc_id, loai_giay_to_id).
- Tiến độ U1: (ho_so_du_hoc_id, giai_doan_ho_so_id).
- Các mã nghiệp vụ/URL và UNIQUE đơn cột khác giữ đúng từ điển; không thêm khóa duy nhất mới.

Index thường trong từng bảng, bao gồm index hỗ trợ FK:

| Bảng | Các nhóm cột index thường |
| --- | --- |
| `nguoi_dung` | `(role, trang_thai)` |
| `khu_vuc` | Không thêm ngoài PK/UNIQUE |
| `he_du_hoc` | Không thêm ngoài PK/UNIQUE |
| `nganh_hoc` | `(ten_nganh)` |
| `nhan_vien` | Không thêm ngoài PK/UNIQUE |
| `hoc_sinh` | `(he_du_hoc_mong_muon_id)`; `(nganh_mong_muon_id)`; `(khu_vuc_mong_muon_id)` |
| `truong` | `(khu_vuc_id, trang_thai)`; `(ten_truong)` |
| `chuong_trinh_truong` | `(he_du_hoc_id, nganh_hoc_id)`; `(trang_thai, nam_tuyen_sinh, thang_nhap_hoc)`; `(nganh_hoc_id)` |
| `ho_so_du_hoc` | `(hoc_sinh_id, created_at)`; `(nhan_vien_id, trang_thai)`; `(chuong_trinh_truong_id)`; `(nguoi_chot_giay_to_id)` |
| `loai_giay_to` | Không thêm ngoài PK/UNIQUE |
| `giai_doan_ho_so` | `(giai_doan_cha_id, thu_tu)` |
| `giay_to_ho_so` | `(ho_so_du_hoc_id, trang_thai)`; `(loai_giay_to_id)`; `(nguoi_cap_nhat_id)` |
| `tien_do_ho_so` | `(ho_so_du_hoc_id, trang_thai)`; `(giai_doan_ho_so_id)`; `(nguoi_cap_nhat_id)` |
| `ghi_chu_ho_so` | `(ho_so_du_hoc_id, created_at)`; `(nguoi_tao_id)` |
| `yeu_cau_tu_van` | `(nhan_vien_id, trang_thai, created_at)`; `(nguoi_dung_id, created_at)` |
| `thong_bao` | `(nguoi_nhan_id, da_doc, created_at)`; `(ho_so_du_hoc_id)` |
| `danh_muc_tin` | Không thêm ngoài PK/UNIQUE |
| `tin_tuc` | `(danh_muc_tin_id, trang_thai, xuat_ban_luc)`; `(nguoi_tao_id)` |
| `dich_vu` | `(trang_thai, thu_tu)` |
| `banner` | `(vi_tri, trang_thai, thu_tu)` |

**Toàn bộ 28 FK: ON DELETE RESTRICT / ON UPDATE RESTRICT.** Không CASCADE hoặc SET NULL, kể cả FK nullable. Ví dụ không xóa học sinh khi còn hồ sơ, không xóa hồ sơ khi còn giấy tờ/tiến độ/ghi chú, không xóa danh mục tin khi còn bài viết. Dùng ẩn/ngừng hoạt động theo nghiệp vụ ở stage sau.

Mỗi down() nghiệp vụ chỉ gọi Schema::dropIfExists cho bảng mình sở hữu. Đã kiểm tra thứ tự đảo ngược 20 migration nghiệp vụ không còn bảng con bên ngoài tham chiếu bảng sắp drop; giữ bật kiểm tra FK. Không chạy down() trên kết nối thật trong Stage 3C.

## 4. Migration kỹ thuật và xử lý mặc định Laravel

Ba tệp mặc định `0001_01_01_000000_create_users_table.php`, `0001_01_01_000001_create_cache_table.php`, `0001_01_01_000002_create_jobs_table.php` đã bị bỏ ở lần trước và không khôi phục nguyên tệp. Theo quyết định cuối cùng, khôi phục phần kỹ thuật bằng ba migration riêng dưới đây; không khôi phục users/password_reset_tokens. Đây là thay đổi tệp, không xóa bảng hoặc dữ liệu thật.

| Thứ tự sau nghiệp vụ | Migration kỹ thuật | Bảng tạo | Số cột | FK |
| --- | --- | --- | ---: | ---: |
| 21 | [2026_09_19_000001_create_sessions_table.php](2026_09_19_000001_create_sessions_table.php) | sessions | 6 | 0 |
| 22 | [2026_09_19_000002_create_cache_table.php](2026_09_19_000002_create_cache_table.php) | cache, cache_locks | 3 + 3 | 0 |
| 23 | [2026_09_19_000003_create_jobs_table.php](2026_09_19_000003_create_jobs_table.php) | jobs, job_batches, failed_jobs | 7 + 10 + 7 | 0 |
| **Tổng kỹ thuật khai báo** | **3 migration** | **6 bảng** | **36** | **0** |

- Đối chiếu trực tiếp stub của Laravel 12.69.2 trong vendor: Session/Console/stubs/database.stub, Cache/Console/stubs/cache.stub và Queue/Console/stubs/{jobs,batches,failed_jobs}.stub. Kiểu, default, nullable, PK/UNIQUE/index khớp các stub đang cài; bổ sung engine/charset/collation tường minh. Cột expiration của cả cache/cache_locks là **BIGINT có index**, theo stub phiên bản đang cài.
- Sáu PK kỹ thuật, một UNIQUE failed_jobs.uuid; năm index thường: sessions.user_id, sessions.last_activity, cache.expiration, cache_locks.expiration, jobs.queue. Không có FK/CHECK kỹ thuật. Chi tiết cột tại mục 10 của tài liệu thiết kế.
- **sessions.user_id là ngoại lệ tên cột kỹ thuật**: Laravel DatabaseSessionHandler ghi chính tên này; BIGINT UNSIGNED nullable, có index, không dùng constrained() và không tạo FK tới users hoặc nguoi_dung. Khi auth được ánh xạ ở stage sau, giá trị là ID nguoi_dung. Không đổi FK nghiệp vụ nguoi_dung_id thành user_id.
- Cả sáu bảng dùng InnoDB/utf8mb4/utf8mb4_unicode_ci. down() xóa theo thứ tự ngược trong mỗi migration; các bảng kỹ thuật không phụ thuộc FK nên không ảnh hưởng rollback nghiệp vụ.
- Giữ nguyên .env: **SESSION_DRIVER=database, CACHE_STORE=database, QUEUE_CONNECTION=database**. Đã đủ migration cho bảng hỗ trợ session/cache/queue mặc định. Chưa tạo bảng thật nên chưa xác nhận các driver hoạt động trên database.
- Dự kiến sau khi được phép migrate trên database không có bảng ứng dụng khác: **27 bảng = 20 nghiệp vụ + 6 kỹ thuật khai báo + 1 bảng migrations** do Laravel tự quản lý. Không viết migration riêng cho migrations.
- Không cài Sanctum, không sửa model User, seeder/factory, routes hoặc authentication. User hiện còn là model mẫu; stage auth phải ánh xạ `protected $table = 'nguoi_dung';` và điều chỉnh thuộc tính/cơ chế theo schema đã chốt. Không thêm name/remember_token/email_verified_at vào nguoi_dung để phục vụ model mẫu. Bộ migration không đồng nghĩa authentication đã sẵn sàng.

## 5. MariaDB 10.4.32 và ngoại lệ đã duyệt

- Tạo bảng/cột, ENUM, UNIQUE/index và FK bằng Laravel Schema Builder. Laravel 12.69.2 không có phương thức CHECK gốc trong Blueprint; riêng **24 CHECK** dùng DB::statement với ALTER TABLE ... ADD CONSTRAINT ... CHECK trong up(). Không phát sinh bảng/cột nào từ các câu lệnh này.
- ENUM giữ nguyên toàn bộ giá trị, thứ tự và default của tài liệu. BOOLEAN dùng kiểu boolean do Schema Builder biên dịch và có CHECK IN (0, 1).
- created_at/updated_at **nghiệp vụ** là DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, không dùng timestamps() (nullable TIMESTAMP) và không thêm ON UPDATE CURRENT_TIMESTAMP. Backend cập nhật updated_at sau này. Thời gian trong bảng kỹ thuật giữ kiểu framework, gồm epoch INT và failed_jobs.failed_at TIMESTAMP.
- Dùng InnoDB, utf8mb4, utf8mb4_unicode_ci; không dùng collation _0900_ hoặc tính năng riêng của MySQL 8. FK được tạo bằng cú pháp FOREIGN KEY ... REFERENCES đầy đủ, không dùng cú pháp REFERENCES rút gọn.
- CHECK xét NULL tường minh cho cặp GPA/thang, bộ học phí/tiền tệ/chu kỳ, cặp chốt giấy tờ, nội dung bổ sung/lý do miễn và ngày hoàn thành. Trạng thái NULL của tiến độ tính toán không thể đi kèm ngay_hoan_thanh khác NULL.
- **Ngoại lệ được chấp thuận:** không tạo CHECK (giai_doan_cha_id <> id) vì id là AUTO_INCREMENT. Giữ nguyên id, giai_doan_cha_id nullable, self-FK RESTRICT và CHECK thu_tu > 0. Backend ở stage sau phải chặn tự làm cha và chu trình. Ngoại lệ này đã được chú thích trực tiếp trong [migration giai đoạn](2026_09_18_000011_create_giai_doan_ho_so_table.php); không tự thêm trigger/cột/bảng.
- UNIQUE của chương trình vẫn cho phép nhiều hàng có ngành NULL. Như tài liệu đã chốt, backend sau này phải khóa trường và kiểm tra trùng cho mọi đường tạo/sửa/import; migration không thêm ngành giả/cột sinh.

Căn cứ tương thích: [MariaDB — CONSTRAINT](https://mariadb.com/docs/server/reference/sql-statements/data-definition/constraint) mô tả CHECK và giới hạn AUTO_INCREMENT; [MariaDB — CREATE TABLE](https://mariadb.com/docs/server/server-usage/tables/create-table) lưu ý cú pháp REFERENCES rút gọn ở các phiên bản cũ; [MariaDB — Indexes](https://mariadb.com/docs/server/mariadb-quickstart-guides/mariadb-indexes-guide) mô tả UNIQUE với NULL. API Schema Builder đã đối chiếu mã nguồn Laravel 12.69.2 đang cài trong vendor.

## 6. Kiểm tra đã hoàn thành

- Kiểm tra cú pháp PHP của **23 migration** với PHP 8.2.12: đạt.
- Laravel Pint trên thư mục migrations: đạt.
- Biên dịch up()/down() của 23 migration bằng cả MySqlGrammar với ngữ cảnh MariaDB 10.4.32 và MariaDbGrammar của Laravel đang cài: đạt; 26 bảng tạo và 26 bảng drop được thu thập ngoại tuyến.
- Bộ kiểm tra riêng chỉ dùng autoload của vendor, thay các facade bằng đối tượng thu thập schema/SQL; không bootstrap ứng dụng, không đọc .env, không chạy Artisan. PDO bị chặn bằng hàm ném lỗi; mọi câu SQL chỉ được thu thập trong bộ nhớ.
- Đối chiếu 222 cột về tên/thứ tự, kiểu, độ dài, precision, nullable, default, enum; 20 PK; 22 UNIQUE; 31 index thường; 28 FK/đích/RESTRICT; 24 CHECK: đạt. Đối chiếu cả thứ tự tạo và thứ tự drop ngược, tên ràng buộc, chỉ mục hỗ trợ: đạt.
- Đối chiếu schema của sáu bảng kỹ thuật với chính các stub Laravel đang cài: đạt; 36 cột, 6 PK, 1 UNIQUE, 5 index thường, 0 FK/CHECK.
- ERD khớp đủ 222 thuộc tính và 28 cạnh FK/đích; danh sách 20 bảng trong quy ước đặt tên khớp từ điển và migration. Không có Schema::create cho users hoặc tên nghiệp vụ bị plural hóa. Tổng UNIQUE/index/CHECK chỉ tính nghiệp vụ vẫn là 22/31/24.
- Bộ 20 migration nghiệp vụ PHP, model User và .env được giữ nguyên; chỉ thêm 3 migration kỹ thuật và đồng bộ 5 tệp tài liệu theo yêu cầu. Không có cột/FK nghiệp vụ nào cần đổi nên số 222/28 không thay đổi.

**Giới hạn kiểm chứng:** chưa thực thi DDL trên MariaDB, chưa có bảng thật, chưa chạy kiểm thử dữ liệu/constraint bằng INSERT hoặc rollback thật. Kết quả trên là kiểm tra cú pháp, biên dịch và review tĩnh; không phải tuyên bố migrate thực tế đã thành công.

**Dừng tại đây để người dùng review migration. Không chạy artisan migrate hay triển khai phần khác.**
