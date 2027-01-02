<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Trạng thái Build"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Tổng lượt tải"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Phiên bản ổn định mới nhất"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="Giấy phép"></a>
</p>

## Giới thiệu về Laravel

Laravel là một framework ứng dụng web với cú pháp rõ ràng, tinh tế. Chúng tôi tin rằng việc phát triển phần mềm phải là một trải nghiệm thú vị và sáng tạo để thực sự trọn vẹn. Laravel giúp giảm bớt sự phức tạp bằng cách đơn giản hóa các tác vụ phổ biến trong nhiều dự án web, chẳng hạn như:

- [Hệ thống định tuyến (routing) đơn giản, nhanh chóng](https://laravel.com/docs/routing).
- [Container quản lý dependency injection mạnh mẽ](https://laravel.com/docs/container).
- Hỗ trợ nhiều back-end lưu trữ [session](https://laravel.com/docs/session) và [cache](https://laravel.com/docs/cache).
- [ORM cơ sở dữ liệu (Eloquent)](https://laravel.com/docs/eloquent) trực quan, giàu biểu đạt.
- [Quản lý migration schema](https://laravel.com/docs/migrations) không phụ thuộc vào loại cơ sở dữ liệu.
- [Xử lý tác vụ nền (queues)](https://laravel.com/docs/queues) mạnh mẽ.
- [Truyền phát sự kiện thời gian thực (broadcasting)](https://laravel.com/docs/broadcasting).

Laravel dễ tiếp cận, mạnh mẽ và cung cấp đầy đủ công cụ cần thiết cho các ứng dụng lớn, ổn định.

## Dữ liệu người dùng và đặt lại mật khẩu

Trường `identity_number` được mã hóa bằng khóa ứng dụng của Laravel (`APP_KEY`) và được ẩn khi serialize model. Email và số điện thoại vẫn giữ ở dạng chưa mã hóa. Các bản ghi OTP đặt lại mật khẩu lưu mã băm có khóa (keyed digest) của email hoặc số điện thoại thay vì lưu trực tiếp định danh đó.

Hãy giữ bí mật và sao lưu `APP_KEY` cẩn thận. Nếu làm mất khóa này, bạn sẽ không thể giải mã được dữ liệu; việc thay đổi khóa (rotate) cần có kế hoạch xử lý các số định danh đã mã hóa hiện có và sẽ làm vô hiệu các mã OTP đặt lại mật khẩu đang chờ xử lý.

### Định danh và xoay pepper

`PUT /api/me/identity` yêu cầu Bearer token và JSON gồm `identity_type` (`cccd`, `cmnd` hoặc `passport`), `identity_number` và `current_password`. API chỉ cập nhật user hiện tại, không trả về số định danh và giới hạn 6 lần/phút. Số được bỏ khoảng trắng, dấu gạch nối và chuyển thành chữ hoa trước khi lưu mã hóa và kiểm tra trùng toàn hệ thống, kể cả khác loại giấy tờ. Các dấu khác được giữ nguyên. Việc lưu không xác minh giấy tờ hay tuổi; thay đổi số hoặc loại giấy tờ sẽ xóa trạng thái xác minh tuổi trước đó.

Trước khi dùng API, cấu hình `IDENTITY_PEPPER_CURRENT_VERSION` và `IDENTITY_PEPPER_CURRENT` trong môi trường bí mật. Key là 32 byte ngẫu nhiên mã hóa Base64; có thể tạo riêng trên máy tin cậy bằng `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`. Không commit key, không dùng chung với `APP_KEY`, và sao lưu an toàn cả hai. Thiếu hoặc sai key khiến API định danh trả 503 thay vì bỏ qua kiểm tra trùng; đăng nhập và các API khác không phụ thuộc pepper này.

Khi đổi pepper:

1. Đặt phiên bản cũ/key cũ vào `IDENTITY_PEPPER_PREVIOUS_VERSION` và `IDENTITY_PEPPER_PREVIOUS`; đặt phiên bản mới lớn hơn và key mới vào hai biến `CURRENT`.
2. Nạp lại cấu hình và khởi động lại **tất cả** instance/worker. Instance còn dùng cấu hình cũ sẽ từ chối cập nhật định danh sau khi phiên bản mới được kích hoạt, thay vì bỏ sót trùng.
3. Vận hành Laravel scheduler (`schedule:run` mỗi phút hoặc `schedule:work`). Tác vụ `identity:rotate-pepper` cập nhật tối đa 100 bản ghi mỗi phút; người dùng gửi lại định danh cũng được cập nhật ngay. Không thay đổi mật khẩu hoặc yêu cầu người dùng đăng nhập lại. Theo dõi log lỗi của tác vụ.
4. Chỉ bỏ key cũ khi xác nhận không còn bản ghi có `identity_hash` khác null và `identity_pepper_version` khác phiên bản hiện tại. Phải hoàn tất một lần xoay trước khi bắt đầu lần tiếp theo.

Ví dụ kiểm tra tiến độ bằng truy vấn chỉ đọc: `SELECT COUNT(*) FROM users WHERE identity_hash IS NOT NULL AND identity_pepper_version <> 2;` (thay `2` bằng phiên bản hiện tại). Nếu cấu hình sai, thiếu key cũ, dữ liệu thiếu hoặc không giải mã được, tác vụ dừng và cần xử lý; không thể đảm bảo không có gián đoạn khi triển khai sai cấu hình. Scheduler chưa được tự khởi động bởi ứng dụng.

`UserSeeder` chỉ chứa mẫu một tài khoản trống đã được comment và không chạy mặc định. Để sử dụng, bỏ comment, điền thông tin, chọn quyền admin nếu cần và cung cấp `SEED_USER_PASSWORD` qua môi trường; sau khi migrate, chạy `php artisan db:seed --class=UserSeeder`. Mẫu chỉ tạo username mới cùng cài đặt mặc định, không thay đổi user hiện có. Có thể xóa file mẫu khi không cần nữa.

## Hệ số điểm (Score factors)

Bảng tham chiếu `score_factors` được khởi tạo dữ liệu thông qua migration của nó. Bảng này quản lý các hệ số nhân và điều kiện đủ tiêu chuẩn lên bảng xếp hạng cho các chế độ chơi (game mode), độ khó và các bổ trợ/điều chỉnh (modifier).

Quản trị viên (Admin) có thể xem danh sách hệ số qua `GET /api/admin/score-factors`, cập nhật một hệ số qua `PUT /api/admin/score-factors/{id}` với nội dung `{"multiplier": 1.25}`, và xem lịch sử thay đổi qua `GET /api/admin/score-factors/{id}/history`. Các thay đổi được ghi lại cùng ID quản trị viên, giá trị cũ, giá trị mới và dấu thời gian. Việc cập nhật một hệ số sẽ không tính lại các điểm số đã lưu trước đó.

Bản ghi điểm và bảng xếp hạng được tách riêng cho **Hopper**, **Shooter** và **Piano**. Endpoint `POST /api/scores` nhận vào điểm gốc `score` (số nguyên không âm) cùng các trường tùy chọn dưới đây. Giá trị mặc định là Hopper, độ khó thường (`normal`), tốc độ bình thường và không bật modifier:

- `game_mode`: `hopper`, `shooter`, hoặc `piano`. Sử dụng cùng tham số query này cho danh sách điểm, bảng xếp hạng và xóa điểm ở trang admin; nếu bỏ trống sẽ mặc định là Hopper.
- `mode`: `easy`, `normal`, `hard`, `rage` (bí danh của `hard`), hoặc `asian`. Các cờ cũ như `is_easy_mode`, `is_hard_mode`, `is_rage_mode` và `is_asian_mode` vẫn được hỗ trợ, nhưng các độ khó mâu thuẫn nhau sẽ bị từ chối.
- `custom_speed`: từ `1.00` đến `3.00` với tối đa hai chữ số thập phân. Hệ số của nó là `1 + (custom_speed - 1) / 2`; chế độ Endless (`is_endless: true` hoặc trường round cũ) sử dụng hệ số `1x` và không thể chỉ định tốc độ tùy chỉnh cao hơn.
- `is_invert_controls`, `is_last_chance`, `is_no_fail`, `is_relax_mode`, và `is_bot_assist`: các modifier dạng boolean. **No Fail** chỉ khả dụng cho Shooter và Piano và không thể bật cờ `is_normal_mode_passed`.

Đối với một lượt chơi tính điểm xếp hạng (ranked), server sẽ nhân điểm gốc với hệ số của chế độ chơi, độ khó, tốc độ và các modifier đang bật, sau đó cộng thêm **500 điểm** rồi làm tròn một lần đến số nguyên gần nhất (làm tròn lên khi đúng `0.5` — half up). Ví dụ: 100 điểm gốc với độ khó Hard, tốc độ `2.00`, bật Invert, Last Chance và No Fail sẽ cho ra `100 × 1.5 × 1.5 × 1.25 × 0.8 × 0.5 + 500 = 612.5`, làm tròn thành **613**. Điểm cuối cùng cao nhất của mỗi người dùng theo từng beatmap và game mode sẽ được giữ lại. Kể cả điểm gốc bằng 0 vẫn được cộng thêm 500 điểm. Việc thay đổi hệ số chỉ ảnh hưởng đến các lần gửi điểm sau này.

Chế độ **Relax** hoặc **Bot Assist** sẽ trả về kết quả không xếp hạng (`data.ranked: false`, `data.score: 0`) và không làm thay đổi bất kỳ bản ghi điểm hay cờ hoàn thành (`pass`) nào. Phản hồi của lượt chơi xếp hạng sẽ chứa `data.ranked: true`. Khi có truyền `beat` hoặc `beats`, logic tính số lượng beat của Hopper hiện tại sẽ kiểm tra điểm gốc cho cả ba chế độ chơi; nếu không truyền `score`, nó sẽ tự tính điểm gốc. Cả điểm số và điều kiện lượt chơi đều do client gửi lên và không được xác minh độc lập. Shooter và Piano yêu cầu beatmap phải khả dụng cho chế độ được chọn.

Lệnh `php artisan leaderboard:reset {beatmap_id} {game_mode?}` dùng để đặt lại (reset) bảng xếp hạng của một chế độ; mặc định là Hopper.

## Dữ liệu chế độ chơi của Beatmap

Đối với Piano hoặc Shooter, nếu cờ `is_beatmap_can_use_with_*` là `true`, hệ thống sẽ dùng chung trường `beats`; ngược lại sẽ sử dụng trường `beats_for_*` tương ứng. Nếu mảng dữ liệu riêng cho chế độ đó bị thiếu (`null`), chế độ đó sẽ không khả dụng. Phản hồi API của beatmap bao gồm cả các trường dữ liệu thô lẫn hai cờ dẫn xuất là `is_piano_available` và `is_shooter_available`.

## Học Laravel

Laravel có hệ thống [tài liệu hướng dẫn](https://laravel.com/docs) và thư viện video bài giảng đầy đủ, chi tiết nhất trong các framework ứng dụng web hiện đại, giúp bạn bắt đầu một cách dễ dàng.

Ngoài ra, [Laracasts](https://laracasts.com) có hàng nghìn video hướng dẫn về nhiều chủ đề gồm Laravel, PHP hiện đại, kiểm thử (unit testing) và JavaScript. Nâng cao kỹ năng của bạn bằng cách khám phá thư viện video toàn diện của chúng tôi.

Bạn cũng có thể xem các bài học ngắn gọn gắn với dự án thực tế trên [Laravel Learn](https://laravel.com/learn), nơi bạn sẽ được hướng dẫn xây dựng một ứng dụng Laravel từ đầu đồng thời nắm vững kiến thức nền tảng PHP.

## Phát triển với AI Agent (Agentic Development)

Cấu trúc rõ ràng và quy ước nhất quán của Laravel khiến nó trở nên lý tưởng cho các AI coding agent như Claude Code, Cursor và GitHub Copilot. Cài đặt [Laravel Boost](https://laravel.com/docs/ai) để tăng tốc quy trình làm việc với AI của bạn:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost cung cấp cho agent hơn 15 công cụ và kỹ năng giúp xây dựng ứng dụng Laravel theo đúng các tiêu chuẩn thực hành tốt nhất (best practices).

## Đóng góp

Cảm ơn bạn đã cân nhắc đóng góp cho Laravel framework! Hướng dẫn đóng góp có thể được xem trong [tài liệu Laravel](https://laravel.com/docs/contributions).

## Quy tắc ứng xử

Để đảm bảo cộng đồng Laravel luôn chào đón tất cả mọi người, vui lòng xem và tuân thủ [Quy tắc ứng xử (Code of Conduct)](https://laravel.com/docs/contributions#code-of-conduct).

## Lỗ hổng bảo mật

Nếu bạn phát hiện lỗ hổng bảo mật trong Laravel, vui lòng gửi email cho Taylor Otwell qua địa chỉ [taylor@laravel.com](mailto:taylor@laravel.com). Mọi lỗ hổng bảo mật sẽ được xử lý kịp thời.

## Giấy phép

Laravel framework là phần mềm mã nguồn mở được cấp phép theo [giấy phép MIT](https://opensource.org/licenses/MIT).
