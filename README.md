# Rồng Thần Tiểu Ly · SPARKS

[Tiếng Việt](#tiếng-việt) · [English](#english)

![Năm icon minh họa máy chủ, web quản trị, Coin và kim cương, cơ sở dữ liệu, và client game](docs/images/sparks-icons.webp)

Rồng Thần Tiểu Ly gồm máy chủ Java, cổng web SPARKS và trang quản trị PHP. Dự án dùng tài khoản Hiệp Sĩ Tiểu Ly (HSO) để đăng nhập và đổi Coin HSO lấy kim cương NRO.

Rồng Thần Tiểu Ly includes a Java game server, the SPARKS player website, and a PHP admin panel. Hiệp Sĩ Tiểu Ly (HSO) accounts provide sign-in and a shared Coin wallet that players can exchange for NRO diamonds.

~~~mermaid
flowchart TD
    C["Game client"] -->|"TCP 1707"| J["NRO Java"]
    W["NRO Web / Admin"] -->|"Loopback 707"| J
    J -->|"Account authentication"| H["HSO Web API"]
    W -->|"Login and wallet"| H
    W --> R[("NRO database · rto")]
    J --> R
    H --> A[("HSO database")]
    H -->|"Exchange orders"| R
~~~

## Tiếng Việt

[Chuẩn bị](#chuẩn-bị) · [Windows](#cài-trên-windows-với-xampp) · [Coin](#kiểm-thử-coin-và-thu-hồi-kim-cương) · [Ubuntu](#chuyển-sang-ubuntu-trên-proxmox) · [Client](#build-client-unity-và-kết-nối) · [Xử lý lỗi](#xử-lý-lỗi)

### Chuẩn bị

| Thành phần | Đường dẫn hoặc yêu cầu |
| --- | --- |
| Mã nguồn Java | [`server/src`](server/src), Java 17 và Spring Boot 2.6.4 theo [`server/pom.xml`](server/pom.xml) |
| Build và khởi động | Maven Wrapper trong `server/`, đầu ra `server/target/rongthanonline-0.0.1-SNAPSHOT.jar` |
| Tài nguyên game | [`server/resources`](server/resources) chứa icon và JSON; chạy launcher từ `server/` để Java đọc đúng đường dẫn tương đối |
| SQL cài mới | [`rongthan.sql`](rongthan.sql) chứa schema `rto` và dữ liệu mẫu dùng chung như map, NPC, quái, nhiệm vụ và vật phẩm |
| Web và Admin NRO | [`integration/nro-www/WWW`](integration/nro-www/WWW), Apache 2.4, PHP 8.1+ với `pdo_mysql` và `curl` |
| Migration và công cụ cài | [`integration/nro-www`](integration/nro-www), gồm `Database/`, `Config/`, PowerShell, công cụ chẩn đoán và mẫu systemd |
| Tích hợp Java | Mã nguồn phần bổ sung trong [`GameBridge/source`](integration/nro-www/GameBridge/source), patch xác thực HSO trong [`integration/patches`](integration/patches) và các JAR cầu nối tương ứng |
| HSO | Một bản Hiệp Sĩ Tiểu Ly đã hoạt động, có `api/game-auth.php`, `api/game-wallet.php` và tính năng **Tài khoản liên game**. Bản tích hợp tham chiếu dùng HSONTC WebAdmin v52 |
| Client | Project Unity tương thích do quản trị viên cung cấp. Kiểm tra phiên bản trong `ProjectSettings/ProjectVersion.txt` trước khi mở |

SQL cài mới tạo các bảng tài khoản, nhân vật và giao dịch ở trạng thái trống. Chỉ nhập tệp này vào database mới. Khi nâng cấp máy đang chạy, sao lưu cả hai database, giữ dữ liệu hiện có và áp dụng các migration tương ứng sau khi thử phục hồi trên môi trường riêng.

| Kết nối | Cổng mẫu | Phạm vi |
| --- | --- | --- |
| Apache phục vụ NRO và HSO | `80` nội bộ, `443` qua HTTPS | Trang web, đăng ký và trang quản trị |
| MariaDB/MySQL | `3306` | Mạng riêng hoặc loopback |
| HTTP vận hành Java NRO | `707` | Loopback `127.0.0.1`, PHP dùng để gọi cầu nối quản trị |
| Giao thức game | `1707/TCP` | Client SPARKS trên máy chủ, LAN tin cậy hoặc VPN |
| NroPower cho Windows | `17617` theo mẫu | Tùy chọn cho máy vận hành có bộ điều khiển tương thích, giữ loopback |

### Cài trên Windows với XAMPP

#### 1. Chuẩn bị XAMPP và build Java

Cài Git, **JDK 17** và XAMPP có PHP 8.1 trở lên. Với máy đang có HSO, kiểm tra site HSO và MariaDB trước. Từ XAMPP Control Panel, bật **Apache** và **MySQL**, rồi mở PowerShell.

~~~powershell
$nroRoot = 'C:\Games\RONGTHANONLINE-FULL'
$xampp = 'C:\xampp'
git clone https://github.com/bearbbi08/rongthantieuly.git $nroRoot
$pack = Join-Path $nroRoot 'integration\nro-www'

java -version
& "$xampp\php\php.exe" -v
& "$xampp\php\php.exe" -m | Select-String 'pdo_mysql|curl'

Set-Location (Join-Path $nroRoot 'server')
.\mvnw.cmd -version
.\mvnw.cmd -DskipTests clean package
Test-Path .\target\rongthanonline-0.0.1-SNAPSHOT.jar
~~~

Chọn đường dẫn mới khi clone. Nếu Maven đang dùng Java khác, đặt `JAVA_HOME` đến thư mục JDK 17 đã cài và kiểm tra lại `.\mvnw.cmd -version`. Lần build đầu cần kết nối Maven Central. Bước `package` tạo JAR máy chủ. Giữ bản JAR cầu nối đi kèm và dùng launcher tích hợp ở bước 5 để nạp chúng.

#### 2. Tạo database và cấp quyền

Mở phpMyAdmin trên máy XAMPP. Dùng tài khoản quản trị SQL để tạo database mới và chọn database đó ở thanh bên.

~~~sql
CREATE DATABASE rto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
~~~

| Thứ tự | Tệp | Chức năng |
| --- | --- | --- |
| 1 | `rongthan.sql` | Schema và dữ liệu mẫu của game, dành cho database `rto` trống |
| 2 | `integration/nro-www/Database/01-NRO-WWW.sql` | Liên kết HSO, Admin NRO, cấu hình tỷ lệ và hàng đợi đổi Coin |
| 3 | `integration/nro-www/Database/05-NRO-DIAMOND-RECLAIMS.sql` | Thu hồi kim cương và bổ sung biên nhận cho lượt đổi cũ đã giao |
| 4 | `integration/nro-www/Database/06-NRO-NEW-WEBSITE.sql` | Diễn đàn và cấu hình cửa hàng NPC trên web |
| 5 | Các mẫu `02-USER-WEB.example.sql`, `03-USER-GAME.example.sql`, `07-NRO-NEW-WEBSITE-WEB-GRANTS.example.sql` | Tách quyền PHP và Java. Sửa mật khẩu mẫu và đối chiếu đúng `user@host` trước khi chạy |
| 6 | `04-HSO-COIN-GRANTS.example.sql` | Quyền tối thiểu trên `rto` cho tài khoản SQL của PHP HSO, dùng khi bật ví Coin |

`01-NRO-WWW.sql` có `USE rto`. Nếu dùng tên khác, đồng bộ câu lệnh `USE`, mẫu cấp quyền, JDBC, cấu hình PHP NRO và `nro_wallet.db_name` của HSO. Sau khi nhập, kiểm tra có `rto_hso_account`, `nro_web_coin_exchange`, `nro_web_diamond_reclaim` và `nro_web_forum_post`. Có thể chạy `SELECT CURRENT_USER();` qua từng tài khoản SQL ứng dụng để xác nhận cặp user/host thực tế.

Phần xác thực liên game ở HSO dùng bảng `web_game_auth_clients`. Khởi tạo từ **Admin HSO → Tài nguyên → Tài khoản liên game** hoặc dùng migration của bộ HSO. Nếu sử dụng mục đối soát nạp Coin, nhập `Database/UPGRADE_HSO_COIN_TOPUPS.sql` của bộ HSO vào **database HSO** đang dùng.

#### 3. Cài web và tạo cấu hình

~~~powershell
Set-Location $pack
.\CAI_NRO_WINDOWS.ps1 -Action CopyNro -XamppRoot $xampp -GameRoot $nroRoot
~~~

Với thư mục Apache khác mặc định, truyền `-NroWebRoot`, `-NroBasePath` và `-ApachePort` theo VirtualHost thực tế. Trên máy đang chạy, lưu bản sao database, thư mục site và các tệp cấu hình trước khi nâng cấp. Script lưu các tệp được thay thế dưới `xampp\nro-install-backups`.

| Nguồn từ `integration/nro-www` | Đích mẫu |
| --- | --- |
| Nội dung `WWW/`, gồm các tệp `.htaccess` | `C:\xampp\htdocs\nro\` |
| `Config/nro-www-config.example.php` | `C:\xampp\nro-www-config.php` nếu cài lần đầu |
| Nội dung `GameLogin/nro-hso/` và `GameBridge/nro-web-ops/` | `server\nro-hso\` và `server\nro-web-ops\` trong thư mục NRO |
| `GameBridge/run.bat`, `GameBridge/run-nro-www.cmd` | `server\` |

Với cách chép tay, tạo `server\nro-hso\config.properties` và `server\nro-web-ops\web-ops.properties` từ các mẫu `.example` đi kèm. Khi dùng `NRO_WWW_CONFIG` cho đường dẫn PHP tùy chỉnh, thiết lập cùng đường dẫn cho PHP CLI và tiến trình Apache. Giữ cấu hình thật ngoài Apache DocumentRoot.

#### 4. Kết nối tài khoản HSO và ví Coin

Trong **Admin HSO → Tài nguyên → Tài khoản liên game**, cấp và bật từng mã dùng ở bảng dưới. Lưu giá trị ở đúng tệp của máy triển khai.

| Khóa | Nơi cấu hình | Công dụng |
| --- | --- | --- |
| Khóa HSO của mã `nro` | `server/nro-hso/config.properties` → `nro.hso.key` với `nro.hso.game=nro` | Đăng nhập trong client SPARKS |
| Khóa HSO của mã `nro-web` | `nro-www-config.php` → `hso.key` với `hso.code=nro-web` | Đăng nhập website |
| Khóa HSO của mã `nro-coin` | `nro-www-config.php` → `hso.wallet_key` | Đọc số dư và yêu cầu đổi Coin |
| Khóa vận hành NRO | Cùng một giá trị 64 ký tự hex ngẫu nhiên trong `game.ops_key` của PHP và `nro.www.key` của Java | Trang Admin NRO gọi cầu nối nội bộ |

- Trong JDBC của Java, điền hostname, cổng, database `rto` và user `nro_game`. Trong nhóm `db` của PHP NRO, điền thông tin tương ứng cho `nro_web`.
- Dùng `http://127.0.0.1/hso/api/game-auth.php` cho `nro.hso.url` và `hso.endpoint` khi cả hai chạy cùng máy Apache. Ví Coin dùng `/hso/api/game-wallet.php`. Khi HSO ở máy khác, dùng URL HTTPS hợp lệ của HSO.
- `hso.registration`, `hso.home` và `hso.coin_topup` là link mở từ trình duyệt người chơi. Điền URL web HTTPS thật khi triển khai public. Nếu site HSO dùng web root hoặc cổng Apache khác, chỉnh đường dẫn và cổng tương ứng.
- Đặt `game.ops_port=707` trong PHP khớp với `server.port=707` trong Java. Nếu có tệp `nro-www-config.connections.php`, kiểm tra giá trị kết nối tại đây vì PHP ưu tiên các mục được ghi đè.
- Khi bật ví, cấu hình `nro_wallet.db_name` và `nro_wallet.server_id` trong config HSO. NRO và HSO dùng chung máy MariaDB/MySQL cho luồng trừ Coin và ghi lệnh đổi. `game.server_id` của PHP NRO phải khớp ID trong HSO và dữ liệu game, mặc định là `1`.
- Nếu API HSO trả `403` HTML, kiểm tra Apache error log. Sao lưu rồi hợp nhất [`HSO_FIX/api/.htaccess`](integration/nro-www/HSO_FIX/api/.htaccess) nếu site cần quy tắc cho hai API. Thử GET nội bộ. `405` với `{"error":"method"}` cho biết Apache đã chuyển yêu cầu tới PHP. Kiểm tra khóa qua chức năng kiểm tra kết nối trong Admin.

~~~powershell
curl.exe -i http://127.0.0.1/hso/api/game-auth.php
~~~

#### 5. Tạo quản trị viên và chạy SPARKS

~~~powershell
& "$xampp\php\php.exe" "$xampp\htdocs\nro\tools\create-admin.php" admin

Set-Location (Join-Path $nroRoot 'server')
.\run.bat --check
.\run.bat
~~~

Nhập và xác nhận mật khẩu Admin khi script yêu cầu. Nếu tài khoản Admin đã tồn tại, dùng tài khoản hiện có. Công cụ `create-admin.php admin --reset` dành cho lúc cần đặt lại mật khẩu của đúng tài khoản trên máy quản trị.

| Mục kiểm tra | Điểm truy cập |
| --- | --- |
| Website người chơi | `http://localhost/nro/` |
| Admin NRO | `http://localhost/nro/admin/` |
| TCP SPARKS trên chính máy chủ | `127.0.0.1:1707` |
| Log Java trên Windows | `server/log/nro-startup.log` |

Mở Admin NRO để kiểm tra trạng thái **Đang chạy**. `run.bat --check` kiểm tra Java và các tệp khởi động. Xác nhận SQL, API HSO và client bằng các bước nghiệm thu dưới đây. Dùng một launcher cho mỗi instance. Nếu bản triển khai dùng tích hợp shop trực tiếp, thử `run-nro-shop.cmd --check` trước khi dùng launcher shop thay cho `run.bat`. `server/NroPower/` là bộ điều khiển Windows tùy chọn, cần khóa điều khiển riêng và phần tích hợp Admin tương thích.

### Kiểm thử Coin và thu hồi kim cương

1. Tạo tài khoản thử trên HSO, duyệt tài khoản trong Admin HSO rồi đăng nhập web NRO. Đăng nhập SPARKS bằng cùng tài khoản và tạo một nhân vật nếu vào lần đầu. Kiểm tra lần đăng nhập sau mở đúng hồ sơ.
2. Trong **Admin NRO → Chuyển đổi Coin**, bật thử tỷ lệ. Ví dụ `1000 Coin → 1 kim cương`. Kiểm tra số dư Coin trên HSO trước khi giao dịch.
3. Đổi một lượt từ web NRO. Kiểm tra Coin trừ một lần và đơn hiện **Chờ giao**. Đăng xuất và đăng nhập lại đúng nhân vật để Java xử lý hàng đợi.
4. Kiểm tra số dư kim cương, trạng thái **Đã giao**, **Admin NRO → Giao dịch** và mốc **Nạp tích lũy** trong game. Lặp lại từ web HSO với một giao dịch thử riêng.
5. Trong **Admin NRO → Người chơi → Thu hồi kim cương**, chọn đơn đã giao, số lượng và lý do. Đăng nhập lại để áp dụng. Xem trạng thái và số dư trước/sau trong Admin. Thử một trường hợp số dư hiện tại không đủ để đối chiếu cách xử lý.
6. Với phiếu nạp Coin trên HSO, kiểm tra luồng đối soát trong **Admin HSO → Đối soát nạp Coin** ở môi trường thử. HSO xử lý phiếu nạp và ví. NRO xử lý giao kim cương, ghi nhận lượt nạp trong game và thu hồi theo đơn.

Nếu Coin đã trừ mà đơn vẫn chờ, đối chiếu **mã đơn hiện có** với `nro_web_coin_exchange`, database Java đang đọc và nhân vật đích. Kiểm tra log cầu nối trước khi tạo thêm lượt đổi.

### Chuyển sang Ubuntu trên Proxmox

1. Hoàn thành các bài thử Windows trước. Dừng các thao tác ghi, lưu dữ liệu và tạo bản sao riêng của database HSO, database `rto`, cấu hình PHP/Java, mã liên kết, tài nguyên và bản JAR đã chạy ổn định. Cất khóa và backup ở nơi có giới hạn truy cập.
2. Tạo VM hoặc LXC Ubuntu. Cài dịch vụ rồi đặt NRO ở `/opt/RONGTHANONLINE-FULL/server` và site NRO ở `/var/www/nro`. Khôi phục HSO, `rto` và các tài khoản SQL ứng dụng. Với cài mới, nhập theo thứ tự ở mục Windows.
3. Chép **nội dung** `integration/nro-www/WWW/` vào `/var/www/nro`, gồm `.htaccess`. Ánh xạ `/nro/` qua Apache Alias hoặc VirtualHost. Cho phép các chỉ thị `.htaccess` của NRO ở đúng thư mục web.
4. Đặt cấu hình PHP tại `/etc/nro-www/config.php`, quyền đọc giới hạn cho tiến trình Apache. Chép hai cấu hình Java vào `server/nro-hso/config.properties` và `server/nro-web-ops/web-ops.properties`. Dùng tài khoản dịch vụ `nro` đủ quyền đọc JAR/tài nguyên và ghi log. Xác nhận `JAVA_HOME` và đường dẫn trong `nro.service` trước khi cài service.
5. Khởi động HSO web/API và Apache. Nếu chuyển nguyên database `rto`, Admin NRO đã có trong database. Nếu cài mới, tạo Admin với `php /var/www/nro/tools/create-admin.php admin` sau khi PHP đã đọc được config.

~~~bash
sudo apt update
sudo apt install openjdk-17-jdk git apache2 libapache2-mod-php php-cli php-mysql php-curl mariadb-server

# Từ thư mục gốc của bản checkout, sau khi đã đặt lại cấu hình trên máy đích.
sudo install -m 0644 integration/nro-www/Linux/nro.service /etc/systemd/system/nro.service
sudo systemctl daemon-reload
sudo systemctl enable --now nro
sudo systemctl status nro
sudo journalctl -u nro -n 100 --no-pager
~~~

Nếu build lại trên Linux, chạy `cd server && bash mvnw -DskipTests clean package` trong bản checkout. Nếu chạy tay để đọc log, dừng service trước rồi chạy `bash run-nro-www.sh` trong thư mục `server/`. Nghiệm thu lại đăng nhập, ví, đơn đang chờ và mốc nạp trên máy mới trước khi chuyển người chơi.

### Build client Unity và kết nối

- **Windows**. Mở đúng project Unity bằng phiên bản ghi trong `ProjectSettings/ProjectVersion.txt`. Với Unity 2022.3, mở **File → Build Settings**, chọn **PC, Mac & Linux Standalone → Windows**, chọn kiến trúc phù hợp và **Build** vào một thư mục riêng. Giữ file `.exe` cùng `UnityPlayer.dll` và thư mục `<TênGame>_Data` khi di chuyển.
- **Android**. Cài module Android Build Support, SDK/NDK và OpenJDK tương ứng trong Unity Hub. Chọn **Android → Switch Platform**. Sửa **Product Name**, **Version** và **Bundle Version Code** trong Player Settings. Giữ Application Identifier và khóa ký cũ nếu muốn cài đè bản đã phát hành. Chọn APK để thử cài trực tiếp. Bật AAB khi quy trình phát hành yêu cầu.
- **Chọn SPARKS**. Tìm mục khai báo danh sách server hoặc URL tải danh sách server trong project Unity. Đặt tên hiển thị `SPARKS`, hostname và cổng phù hợp. Trên cùng máy, thử `127.0.0.1:1707`. Từ máy khác, dùng IP LAN của máy NRO trong client và `nro.game.bind-address`, sau đó khởi động lại Java.
- **Qua Internet**. Route HTTP(S) của Cloudflare Tunnel phục vụ web. Client game dùng TCP trên cổng `1707`. Route TCP của Tunnel cần phần mềm phía client như `cloudflared access tcp` hoặc mô hình mạng riêng Client-to-Tunnel với Cloudflare One Client. VPN riêng là một lựa chọn nếu muốn giữ giao thức TCP của Unity. Kiểm tra luồng game bằng một client thực tế ngoài LAN.
- **Tunnel từ LXC**. Origin dùng địa chỉ mà chính connector truy cập được. Nếu Apache nằm trên VM khác, dùng IP nội bộ của VM. Với HTTPS kết thúc tại proxy, thêm đúng IP peer do bạn quản lý vào `trusted_proxies` theo log kết nối. Giữ SQL, cổng `707` và cổng NroPower trong phạm vi nội bộ.

[Unity Windows](https://docs.unity3d.com/2022.3/Documentation/Manual/WindowsStandaloneBinaries.html) · [Unity Android](https://docs.unity3d.com/2022.3/Documentation/Manual/android-BuildProcess.html) · [Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/routing-to-tunnel/protocols/)

### Xử lý lỗi

| Dấu hiệu | Kiểm tra trước |
| --- | --- |
| Thiếu `target/rongthanonline-0.0.1-SNAPSHOT.jar` | Build ở `server/` với JDK 17. Đối chiếu lỗi Maven đầu tiên và tên JAR đầu ra |
| `Table 'rto.rto_hso_account' doesn't exist` | Kiểm tra JDBC đang dùng đúng database rồi áp dụng `01-NRO-WWW.sql` |
| Web trả `503` hoặc báo thiếu cấu hình | Kiểm tra đường dẫn config thực tế, extension `pdo_mysql`, host/cổng SQL, quyền `nro_web` và migration |
| HSO trả `403` HTML, `404`, `401` | `403` HTML liên quan Apache. `404` cần kiểm tra VirtualHost và đường dẫn API. `401` cần đối chiếu mã đã bật và khóa |
| Admin báo sai khóa vận hành | So `game.ops_key` với `nro.www.key` và `game.ops_port` với `server.port`, gồm các giá trị trong `.connections.php` |
| Nút đăng ký tới `127.0.0.1` từ máy người chơi | Sửa `hso.registration` trong cấu hình PHP đang dùng sang URL HTTPS của HSO |
| Web vẫn hiện giao diện cũ | Đối chiếu Apache DocumentRoot/Alias với `admin/kiem-tra-ban-chep.txt`, kiểm tra header `X-Sparks-Coin-Web: nro-2` và làm mới cache |
| Game tắt với mã `1` | Đọc `Caused by:` trong `server/log/nro-startup.log` hoặc journal. Sửa nguyên nhân đầu tiên rồi kiểm tra lại launcher |
| Web mở được, client không kết nối | Xem Java có lắng nghe `1707/TCP` trên đúng interface. Kiểm tra server list, firewall LAN/VPN và transport |
| Build Windows xong không thấy game | Mở lại thư mục output đã chọn, tìm tên sản phẩm `.exe` cạnh `UnityPlayer.dll` và thư mục `_Data`. Nếu thiếu, đọc lỗi cuối trong Unity Console |

Trên XAMPP, chạy `integration/nro-www/KIEM_TRA_NRO_XAMPP.bat` để tạo `KET_QUA_NRO.txt` hoặc chạy `CAI_NRO_WINDOWS.ps1 -Action CheckConnections` với đúng đường dẫn cài đặt. Khi báo lỗi, cung cấp hệ điều hành, bước thực hiện, phiên bản client, mã lỗi và vài dòng log đã che dữ liệu cá nhân.

### Vận hành và giấy phép

Lưu cấu hình đang chạy, SQL sao lưu, khóa HSO/NRO, dữ liệu giao dịch, thông tin đối soát và log người chơi ngoài Git. Kiểm tra phục hồi cả hai database trước mỗi lần chuyển máy hoặc nâng cấp lớn. Tài khoản quản trị web có mật khẩu riêng. Dùng tài khoản người chơi đã duyệt để kiểm thử và kiểm tra nhật ký khi cấp vật phẩm hoặc thu hồi kim cương.

Xem [LICENSE](LICENSE) của repository. Quyền sử dụng và phân phối từng tài nguyên bên thứ ba theo điều khoản tương ứng.

## English

[Requirements](#requirements) · [Windows](#install-on-windows-with-xampp) · [Wallet](#verify-coin-exchange-and-diamond-reclaims) · [Ubuntu](#migrate-to-ubuntu-on-proxmox) · [Unity](#build-the-unity-client-and-connect) · [Troubleshooting](#troubleshooting)

### Requirements

| Component | Path or requirement |
| --- | --- |
| Java source | [`server/src`](server/src), Java 17 and Spring Boot 2.6.4 as specified in [`server/pom.xml`](server/pom.xml) |
| Build and launch | Maven Wrapper in `server/`, output `server/target/rongthanonline-0.0.1-SNAPSHOT.jar` |
| Game data | [`server/resources`](server/resources) contains icons and JSON. Run the launcher from `server/` so Java can resolve relative paths |
| Fresh database | [`rongthan.sql`](rongthan.sql) initializes the `rto` schema and shared maps, NPCs, monsters, quests and item definitions |
| NRO website and admin | [`integration/nro-www/WWW`](integration/nro-www/WWW), Apache 2.4, PHP 8.1+ with `pdo_mysql` and `curl` |
| Migrations and installers | [`integration/nro-www`](integration/nro-www), including `Database/`, `Config/`, PowerShell, diagnostics and a systemd example |
| Java integration | Source additions in [`GameBridge/source`](integration/nro-www/GameBridge/source), the HSO auth patch in [`integration/patches`](integration/patches), and the matching bridge JARs |
| HSO | A working Hiệp Sĩ Tiểu Ly deployment with `api/game-auth.php`, `api/game-wallet.php` and cross-game accounts. The reference integration uses HSONTC WebAdmin v52 |
| Client | A compatible Unity project supplied by the operator. Confirm the editor version in `ProjectSettings/ProjectVersion.txt` |

The seed initializes empty account, character and transaction tables. Import it into a fresh database. For an upgrade, back up both game databases and apply the applicable migrations to a test restore before changing the live installation.

| Connection | Example port | Scope |
| --- | --- | --- |
| Apache for NRO and HSO | `80` internally, `443` over HTTPS | Player websites, registration and admin |
| MariaDB/MySQL | `3306` | Private network or loopback |
| NRO Java operations HTTP | `707` | Loopback, for PHP admin requests to Java |
| Game protocol | `1707/TCP` | SPARKS client on the server, trusted LAN or VPN |
| Windows NroPower | `17617` in the example | Optional compatible Windows controller, kept on loopback |

### Install on Windows with XAMPP

#### 1. Prepare XAMPP and build Java

Install Git, **JDK 17** and XAMPP with PHP 8.1 or newer. Start **Apache** and **MySQL** in the XAMPP Control Panel. Verify an existing HSO site and its database before linking it. Open PowerShell.

~~~powershell
$nroRoot = 'C:\Games\RONGTHANONLINE-FULL'
$xampp = 'C:\xampp'
git clone https://github.com/bearbbi08/rongthantieuly.git $nroRoot
$pack = Join-Path $nroRoot 'integration\nro-www'

java -version
& "$xampp\php\php.exe" -v
& "$xampp\php\php.exe" -m | Select-String 'pdo_mysql|curl'

Set-Location (Join-Path $nroRoot 'server')
.\mvnw.cmd -version
.\mvnw.cmd -DskipTests clean package
Test-Path .\target\rongthanonline-0.0.1-SNAPSHOT.jar
~~~

Choose a new checkout directory. If Maven picks up a different Java version, point `JAVA_HOME` at your JDK 17 installation and run `.\mvnw.cmd -version` again. The first build downloads Maven dependencies. Keep the packaged server JAR and the supplied bridge JARs together. The integrated launcher loads the bridges.

#### 2. Initialize the database and grant access

Use the local phpMyAdmin instance with a database administrator account. Create an empty database and select it in the sidebar before importing.

~~~sql
CREATE DATABASE rto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
~~~

| Order | File | Purpose |
| --- | --- | --- |
| 1 | `rongthan.sql` | Base schema and game catalog for an empty `rto` database |
| 2 | `integration/nro-www/Database/01-NRO-WWW.sql` | HSO account links, web admin, rates and the Coin exchange queue |
| 3 | `integration/nro-www/Database/05-NRO-DIAMOND-RECLAIMS.sql` | Reclaims and receipts for eligible older delivered orders |
| 4 | `integration/nro-www/Database/06-NRO-NEW-WEBSITE.sql` | Forum tables and web-managed NPC shop offers |
| 5 | `02-USER-WEB.example.sql`, `03-USER-GAME.example.sql`, `07-NRO-NEW-WEBSITE-WEB-GRANTS.example.sql` | Separate PHP and Java database access. Set new passwords and match each `user@host` before running |
| 6 | `04-HSO-COIN-GRANTS.example.sql` | Grants the HSO PHP account access to the NRO tables required for Coin exchange |

The first web migration contains `USE rto`. If you choose a custom schema name, use it consistently in SQL, grants, JDBC, NRO PHP and HSO's `nro_wallet.db_name`. Confirm that `rto_hso_account`, `nro_web_coin_exchange`, `nro_web_diamond_reclaim` and `nro_web_forum_post` exist. Use `SELECT CURRENT_USER();` from each application account to confirm how MariaDB/MySQL identifies it.

Initialize `web_game_auth_clients` under **HSO Admin → Resources → Cross-game accounts**, or apply the equivalent HSO migration. If using the HSO Coin top-up reconciliation screen, apply the HSO package's `Database/UPGRADE_HSO_COIN_TOPUPS.sql` to the **HSO database**.

#### 3. Install the website

~~~powershell
Set-Location $pack
.\CAI_NRO_WINDOWS.ps1 -Action CopyNro -XamppRoot $xampp -GameRoot $nroRoot
~~~

For a custom Apache layout, pass the actual `-NroWebRoot`, `-NroBasePath` and `-ApachePort`. For upgrades, back up the databases, the web deployment and its settings. The installer saves replaced files under `xampp\nro-install-backups`.

| Source in `integration/nro-www` | Example destination |
| --- | --- |
| Contents of `WWW/`, including `.htaccess` files | `C:\xampp\htdocs\nro\` |
| `Config/nro-www-config.example.php` | `C:\xampp\nro-www-config.php` for a fresh installation |
| Contents of `GameLogin/nro-hso/` and `GameBridge/nro-web-ops/` | `server\nro-hso\` and `server\nro-web-ops\` under the NRO directory |
| `GameBridge/run.bat`, `GameBridge/run-nro-www.cmd` | `server\` |

For a manual installation, create `server\nro-hso\config.properties` and `server\nro-web-ops\web-ops.properties` from their example files. When using `NRO_WWW_CONFIG` with a custom config location, set the same value for PHP CLI and Apache. Keep deployment settings outside Apache's document root.

#### 4. Set up HSO authentication and the Coin wallet

Issue and enable each client code in **HSO Admin → Resources → Cross-game accounts**. Put each key in the matching deployment file.

| Key | Configuration | Purpose |
| --- | --- | --- |
| HSO code `nro` | `server/nro-hso/config.properties` → `nro.hso.key` with `nro.hso.game=nro` | Sign-in from the SPARKS client |
| HSO code `nro-web` | `nro-www-config.php` → `hso.key` with `hso.code=nro-web` | Sign-in from the NRO website |
| HSO code `nro-coin` | `nro-www-config.php` → `hso.wallet_key` | Read the balance and submit Coin exchanges |
| NRO operations key | Same random 64-character hexadecimal value in PHP `game.ops_key` and Java `nro.www.key` | Admin-to-Java operations |

- Configure the `nro_game` SQL account in Java JDBC and `nro_web` in the PHP `db` section.
- Use `http://127.0.0.1/hso/api/game-auth.php` for `nro.hso.url` and `hso.endpoint` on a shared Apache host. The wallet uses `/hso/api/game-wallet.php`. Use valid HTTPS URLs when HSO is on a separate host.
- Set `hso.registration`, `hso.home` and `hso.coin_topup` to browser-reachable HTTPS URLs for a public deployment. Adjust the `/hso` path and port if your Apache setup differs.
- Match PHP `game.ops_port=707` with Java `server.port=707`. A `nro-www-config.connections.php` file takes precedence for the connection fields it defines.
- Configure `nro_wallet.db_name` and `nro_wallet.server_id` in HSO for Coin exchange. The reference setup uses one MariaDB/MySQL instance for the HSO balance update and the NRO queue insertion. Match NRO `game.server_id` to the HSO setting and the deployed shard. The example uses `1`.
- For an HTML `403` from the HSO API, inspect Apache's error log and merge the [`HSO_FIX/api/.htaccess`](integration/nro-www/HSO_FIX/api/.htaccess) rules if required. A loopback GET that returns `405` and `{"error":"method"}` confirms that PHP received the request. Use the admin connection check to validate credentials.

~~~powershell
curl.exe -i http://127.0.0.1/hso/api/game-auth.php
~~~

#### 5. Create the administrator and launch SPARKS

~~~powershell
& "$xampp\php\php.exe" "$xampp\htdocs\nro\tools\create-admin.php" admin

Set-Location (Join-Path $nroRoot 'server')
.\run.bat --check
.\run.bat
~~~

Enter and confirm the admin password when prompted. Keep the existing account during upgrades. Run `create-admin.php admin --reset` on the operator's machine if that account needs a password reset.

| Check | Location |
| --- | --- |
| Player website | `http://localhost/nro/` |
| NRO admin | `http://localhost/nro/admin/` |
| SPARKS from the same machine | `127.0.0.1:1707` |
| Java startup log on Windows | `server/log/nro-startup.log` |

Open NRO Admin and confirm the server status is **Running**. The `--check` command verifies Java and launcher inputs. Verify database access, HSO auth and the client separately. Run one launcher per instance. If your deployment uses the live NPC shop extension, run `run-nro-shop.cmd --check` before using the shop launcher in place of `run.bat`. `server/NroPower/` is an optional Windows controller that needs its own local key and compatible admin integration.

### Verify Coin exchange and diamond reclaims

1. Register a test player through HSO and approve the account. Sign in to NRO web and SPARKS using the same account. Create a character on first login and check that a later login opens the same character.
2. Enable a test rate under **NRO Admin → Coin Exchange**, for example `1000 Coin → 1 diamond`. Record the opening HSO Coin balance.
3. Exchange once through NRO web. Confirm one Coin deduction and a **Pending** order. Sign out of SPARKS and sign in again with the target character to process the queue.
4. Check the diamond balance, **Delivered** status, **NRO Admin → Transactions** and the cumulative recharge milestone in game. Repeat with a separate test order from the HSO site.
5. In **NRO Admin → Players → Diamond Reclaims**, choose a delivered order, enter an amount and record a reason. Sign in again to apply the request and check the before/after balances. Test the insufficient-balance outcome.
6. For HSO Coin top-ups, test the reconciliation workflow in a staging database. HSO owns top-ups and the Coin wallet. NRO processes diamond delivery, in-game recharge history and reclaims against a delivered order.

If Coin was deducted and delivery remains pending, look up the **existing order** in `nro_web_coin_exchange`. Check the Java database, target character and bridge log before attempting another transaction.

### Migrate to Ubuntu on Proxmox

1. Complete the Windows checks. Pause writes and back up both databases, the PHP and Java configurations, account links, game resources and the known working JARs. Keep backups and secrets in access-controlled storage.
2. Prepare an Ubuntu VM or LXC. Put NRO at `/opt/RONGTHANONLINE-FULL/server` and the website at `/var/www/nro`. Restore both databases and recreate the application grants. For a new deployment, use the install order in the Windows section.
3. Copy the **contents** of `integration/nro-www/WWW/` and its `.htaccess` files into `/var/www/nro`. Map `/nro/` to it with an Apache Alias or VirtualHost and allow the site's required `.htaccess` directives.
4. Place the PHP config in `/etc/nro-www/config.php` and restrict access to the Apache service. Put the Java config files in `server/nro-hso/config.properties` and `server/nro-web-ops/web-ops.properties`. Run Java under a dedicated `nro` service account with access to its resources and log directory. Check the service's working directory and `JAVA_HOME`.
5. Start HSO web/API and Apache before the NRO service. A full `rto` restore includes the NRO admin account. For a new database, run `php /var/www/nro/tools/create-admin.php admin` after PHP can read the configuration.

~~~bash
sudo apt update
sudo apt install openjdk-17-jdk git apache2 libapache2-mod-php php-cli php-mysql php-curl mariadb-server

# Run from the checkout root after preparing the deployment files and paths.
sudo install -m 0644 integration/nro-www/Linux/nro.service /etc/systemd/system/nro.service
sudo systemctl daemon-reload
sudo systemctl enable --now nro
sudo systemctl status nro
sudo journalctl -u nro -n 100 --no-pager
~~~

To rebuild, run `cd server && bash mvnw -DskipTests clean package` in the Linux checkout. For a foreground diagnostic run, stop the service first and run `bash run-nro-www.sh` from `server/`. Repeat the account, wallet, pending-order and recharge milestone checks before moving players to the new host.

### Build the Unity client and connect

- **Windows**. Use the Unity editor version from `ProjectSettings/ProjectVersion.txt`. In Unity 2022.3, open **File → Build Settings**, select **PC, Mac & Linux Standalone → Windows**, choose the architecture and build into a dedicated folder. Keep the `.exe`, `UnityPlayer.dll` and `<GameName>_Data` folder together.
- **Android**. Install Android Build Support with the matching SDK/NDK and OpenJDK in Unity Hub. Select **Android → Switch Platform**. Set **Product Name**, **Version** and **Bundle Version Code** in Player Settings. Keep the same Application Identifier and signing key for upgrades to an existing app. Use an APK for direct device testing and an AAB when your distribution channel requires one.
- **SPARKS endpoint**. Locate the server list or the server-list URL in the Unity project. Use `SPARKS` as the display name and set the appropriate host and port. Test `127.0.0.1:1707` from the NRO machine. For a LAN client, use the NRO server's LAN IP and set `nro.game.bind-address` to that interface, then restart Java.
- **Internet access**. Publish the web app through an HTTP(S) Cloudflare Tunnel route. The game uses TCP on `1707`. A published TCP route requires client-side transport such as `cloudflared access tcp`, or a private Client-to-Tunnel network with the Cloudflare One Client. A private VPN can carry Unity's existing TCP connection. Verify with an actual game client outside the LAN.
- **Tunnel from an LXC**. Set the origin to an address reachable from the connector. Use the Apache VM's internal IP when its service runs on a different host. For TLS termination at a proxy, configure only the verified peer IP in `trusted_proxies`. Keep SQL, Java operations and NroPower ports internal.

[Unity Windows](https://docs.unity3d.com/2022.3/Documentation/Manual/WindowsStandaloneBinaries.html) · [Unity Android](https://docs.unity3d.com/2022.3/Documentation/Manual/android-BuildProcess.html) · [Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/routing-to-tunnel/protocols/)

### Troubleshooting

| Symptom | First check |
| --- | --- |
| Missing `target/rongthanonline-0.0.1-SNAPSHOT.jar` | Build from `server/` using JDK 17. Read the first Maven failure and confirm the output name |
| `Table 'rto.rto_hso_account' doesn't exist` | Confirm the JDBC database and apply `01-NRO-WWW.sql` to it |
| Web `503` or missing configuration | Check the active PHP config, `pdo_mysql`, database host and port, `nro_web` grants and migrations |
| HSO HTML `403`, `404` or `401` | Check Apache for HTML `403`, routing for `404`, and the enabled client code plus key for `401` |
| Admin operations key mismatch | Compare PHP `game.ops_key` and Java `nro.www.key`, then compare `game.ops_port` with `server.port`. Check the `.connections.php` overrides |
| Registration opens `127.0.0.1` on a remote player machine | Point the active NRO PHP `hso.registration` to the HSO HTTPS registration URL |
| Apache still serves the old site | Check the active DocumentRoot or Alias against `admin/kiem-tra-ban-chep.txt`, look for `X-Sparks-Coin-Web: nro-2` and refresh caches |
| Launcher exits with code `1` | Read the first `Caused by:` in `server/log/nro-startup.log` or the systemd journal |
| Site loads and the game does not connect | Check the `1707/TCP` listener, bind address, LAN/VPN firewall and client server list |
| Windows build has no game executable | Open the selected output folder. Look for the product `.exe` beside `UnityPlayer.dll` and the `_Data` folder, then review Unity Console errors |

On XAMPP, run `integration/nro-www/KIEM_TRA_NRO_XAMPP.bat` to produce `KET_QUA_NRO.txt`, or run `CAI_NRO_WINDOWS.ps1 -Action CheckConnections` with the deployed paths. Include the operating system, client version, exact step, error code and a redacted log excerpt when reporting an issue.

### Operations and license

Keep runtime configs, database backups, HSO/NRO keys, transaction records, reconciliation details and player logs outside Git. Verify backups of both databases before a major upgrade or migration. Use a dedicated admin password and an approved player account for testing. Review the audit log after granting items or reclaiming diamonds.

See the repository's [LICENSE](LICENSE). Third-party assets are subject to their respective terms.
