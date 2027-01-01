# Cài và kiểm tra runtime — WEB-003

Yêu cầu gốc: [phân công](assigne_list.md), [architecture](design/ARCHITECTURE.md), [issue #3](https://github.com/nguyenthihuyenlinh236/mat3542_library_team_8_no_4/issues/3). Không sửa tài liệu giảng viên hoặc tự hạ phiên bản khi cài thất bại.

## Chọn hệ điều hành và PHP CLI

Từ [clone sạch](../README.md), chọn một cách cài. Nếu đã có đúng phiên bản, chuyển tới mục 4. Các mục 1–3 là quy trình cài riêng trên Linux của mốc 14/12/2026.

**Windows x64, PowerShell**

1. Cài Git for Windows, [Node 26.x kèm npm](https://nodejs.org/en/download) và [MySQL Community Server 8.4 LTS](https://dev.mysql.com/downloads/mysql/) kèm client. Chọn cổng local 3306, cấu hình tài khoản quản trị chỉ dùng để khởi tạo DB và bật dịch vụ. Thêm thư mục bin của MySQL vào PATH.
2. Tải [PHP 8.6.x Windows](https://windows.php.net/download/) x64 NTS cho CLI và Visual C++ Redistributable tương ứng. Kiểm tra checksum, giải nén vào thư mục riêng, ví dụ `C:\Tools\php86`. Nếu chưa có php.ini, sao chép php.ini-development thành php.ini ở đó. Đặt `extension_dir` trỏ tới thư mục ext của bản này. Bật các dòng `extension=pdo_mysql`, `extension=mbstring`, `extension=fileinfo`, `extension=openssl` nếu chưa nạp. Không nạp trùng module tĩnh.
3. Chọn đúng bản cho terminal PHP, sửa đường dẫn theo máy.

```powershell
$env:Path = "C:\Tools\php86;$env:Path"
$env:PHPRC = 'C:\Tools\php86\php.ini'
Get-Command -Name @('php', 'node', 'npm.cmd', 'mysql')
Get-Service *mysql*
```

Sau khi chọn PHP, kiểm tra `php --ini`, `php -m` và `php -r 'echo PHP_BINARY, PHP_EOL; print_r(password_algos());'`. Trên Windows giữ PHPRC trỏ đến ini có DLL, chép các thiết lập timezone và session từ [runtime/php.ini](../runtime/php.ini) vào ini đó. Không chạy với `-c runtime/php.ini` nếu làm mất DLL. Chạy `php final-api/tests/registration_password.php` từ gốc để kiểm tra dev. Windows native chưa được kiểm thử ở checkpoint này.

**Ubuntu hoặc WSL2 Ubuntu**

Dùng cùng distro cho Git, PHP, Node và MySQL. Kiểm tra `command -v php node npm mysql` để tránh chọn bản Windows. Nếu kho đã cấu hình có đúng phiên bản, cài PHP CLI 8.6 và gói mysql, mbstring, common cùng phiên bản, Node 26 kèm npm và MySQL 8.4 server/client. Kiểm tra dịch vụ bằng `systemctl status mysql` nếu dùng systemd, hoặc `service mysql status`. Nếu thiếu bản phù hợp, dùng mục 1–3 bên dưới trên Ubuntu 26.04 x64. Cần Bash, curl, tar, xz, sha256sum, APT và dpkg-deb. Sau khi cài riêng, chọn PATH trong mỗi terminal cần dùng.

```bash
export PATH="$HOME/.local/opt/php-8.6.0/bin:$HOME/.local/opt/node-v26.14.0-linux-x64/bin:$PATH"
```

**Giữ đúng php.ini.** Xem `php --ini` để biết Loaded Configuration File và các file quét thêm. Nếu cần, chọn file CLI đang dùng bằng `export PHPRC=/etc/php/8.6/cli/php.ini` (ví dụ Ubuntu). Đặt `date.timezone = Asia/Ho_Chi_Minh` và đối chiếu các thiết lập session, log, upload trong [mẫu](../runtime/php.ini) với file thực, giữ nguyên extension và đường dẫn cục bộ. Đảm bảo session.save_path tồn tại và PHP có quyền ghi. Khởi động lại CLI server khi đổi ini.

`-c runtime/php.ini` thay file chính và [env.sh.example](../runtime/env.sh.example) đặt lại PHPRC. Chỉ dùng trực tiếp với bản đã tích hợp đủ module như mục 2, hoặc khi đã xác minh lại toàn bộ extension. Với bản build tĩnh mục 2, từ gốc repo có thể đặt `export PHPRC="$PWD/runtime/php.ini"` trước mục 4. Nếu mất driver, mở terminal sạch và chọn lại ini của bản cài.

## Nguồn và phạm vi

- [PHP release JSON](https://www.php.net/releases/index.php?json&version=8.6.0): PHP 8.6.0, source tar.xz và SHA-256. [Hướng dẫn PHP Debian/Ubuntu](https://www.php.net/manual/en/install.unix.debian.php) phân biệt gói distro với bản upstream.
- [Node release index](https://nodejs.org/dist/index.json) xác nhận v26.14.0 là LTS Lithium, kèm npm 11.21.3; [checksum upstream](https://nodejs.org/dist/v26.14.0/SHASUMS256.txt). Chọn mốc trong assignment, không dùng Node 24 đang có sẵn để báo đạt Node 26.
- [Vue quick start](https://vuejs.org/guide/quick-start.html), [metadata Vue 3.5.47](https://registry.npmjs.org/vue/3.5.47). Vue là dependency của dự án #6, không phải CLI phải cài global. Không chạy create-vue hoặc tạo manifest/lockfile trong #3.
- [MySQL 8.4 Linux generic](https://dev.mysql.com/downloads/mysql/8.4.html?os=2), [cài binary](https://dev.mysql.com/doc/refman/8.4/en/binary-installation.html), [cài gói Debian](https://dev.mysql.com/doc/refman/8.4/en/linux-installation-debian.html). Dùng MySQL Community 8.4 LTS thật, không thay bằng MariaDB.

Các lệnh user-local dưới đây dành riêng cho **Ubuntu 26.04 x86_64/glibc (kể cả WSL2)**, chạy bằng user thường. Kiểm tra `cat /etc/os-release; uname -m` trước. Máy khác chọn đúng installer/architecture từ nguồn trên; không dùng tar Linux x64 trên Windows native, ARM hoặc musl.

Không sửa `/etc`, shell profile, Node mặc định, datadir DB sẵn có hay tài liệu trong `docs/final-api/`. Binaries, compiler và dữ liệu nằm ngoài repo dưới `$HOME/.local/opt` và `$HOME/.local/share/web-library`. Lệnh có guard dừng nếu đích đã tồn tại: đối chiếu bản cài hiện có, không xóa/ghi đè để chạy lại.

## 1. Node/npm user-local

Tại root repo, tải bản mốc và đối chiếu SHA-256 từ upstream, sau đó chọn PATH như phần đầu tài liệu.

```bash
(
  set -eu
  mkdir -p "$HOME/.local/opt"
  test ! -e "$HOME/.local/opt/node-v26.14.0-linux-x64"
  work=$(mktemp -d)
  cd "$work"
  curl -fSLO https://nodejs.org/dist/v26.14.0/node-v26.14.0-linux-x64.tar.xz
  curl -fsSLO https://nodejs.org/dist/v26.14.0/SHASUMS256.txt
  grep ' node-v26.14.0-linux-x64.tar.xz$' SHASUMS256.txt | sha256sum -c -
  tar -xJf node-v26.14.0-linux-x64.tar.xz -C "$HOME/.local/opt"
)
```

npm đi kèm Node, không cần `sudo npm install -g npm`. Không thay symlink Node hoặc cài manager thứ hai.

## 2. PHP 8.6.0 và extensions

Tại lần kiểm kê, APT chỉ có PHP 8.5, không có php8.6-cli; **không cài PHP 8.5 để báo đạt**. PHP upstream có source 8.6.0. Vì máy Codex thiếu compiler/pkg-config và sudo không chạy được không cần mật khẩu, có thể build bằng toolchain Ubuntu giải nén trong user home. Không chạy dpkg install hoặc thay libc hệ thống.

Trên máy đã có compiler/development headers phù hợp có thể dùng chúng thay sysroot; vẫn giữ source/checksum/options và prefix riêng. Cách user-local đã dùng trên Ubuntu 26.04 x64:

```bash
(
  set -eu
  prefix="$HOME/.local/opt/php-8.6.0"
  tools="$HOME/.local/opt/web-library-build-tools"
  test ! -e "$prefix"
  test ! -e "$tools"
  mkdir -p "$tools"
  work=$(mktemp -d)
  mkdir -p "$work/lists/partial" "$work/cache/archives/partial" "$work/debs"
  # Làm mới metadata riêng; không thay lists/cache hoặc nguồn APT hệ thống.
  apt-get -o Dir::State::lists="$work/lists" -o Dir::Cache="$work/cache" \
    -o Debug::NoLocking=1 update
  cd "$work/debs"
  apt-get -o Dir::State::lists="$work/lists" download \
    gcc-15-x86-64-linux-gnu cpp-15-x86-64-linux-gnu gcc-15-base libgcc-15-dev \
    binutils-x86-64-linux-gnu binutils-common libbinutils libsframe3 \
    libctf0 libctf-nobfd0 libgprofng0 libc6 libc6-dev linux-libc-dev libgcc-s1 \
    make pkgconf-bin libpkgconf7 libssl-dev libssl3t64 libonig-dev libonig5 libargon2-dev libargon2-1 \
    libisl23 libmpc3 libmpfr6 zlib1g zlib1g-dev libzstd1
  for package in *.deb; do dpkg-deb -x "$package" "$tools"; done
  # Sysroot riêng cần alias đường dẫn loader cho layout merged-/usr.
  mkdir -p "$tools/lib64"
  ln -s ../usr/lib/x86_64-linux-gnu/ld-linux-x86-64.so.2 \
    "$tools/lib64/ld-linux-x86-64.so.2"
  cd "$work"
  curl -fsSLO https://www.php.net/distributions/php-8.6.0.tar.xz
  printf '%s\n' '5f84beaa3d763aee1e4feed99bf54ec692c383b322e25626807b589238c3a087  php-8.6.0.tar.xz' | sha256sum -c -
  tar -xJf php-8.6.0.tar.xz
  export PATH="$tools/usr/bin:$PATH"
  export LD_LIBRARY_PATH="$tools/usr/lib/x86_64-linux-gnu"
  export CC="$tools/usr/bin/x86_64-linux-gnu-gcc-15 --sysroot=$tools"
  export CPP="$CC -E"
  mkdir -p "$prefix/lib"
  cp -L "$tools/usr/lib/x86_64-linux-gnu/libargon2.so.1" "$prefix/lib/"
  export CFLAGS="-O2" LDFLAGS="--sysroot=$tools -Wl,-rpath,$prefix/lib"
  export PKG_CONFIG="$tools/usr/bin/pkgconf"
  export PKG_CONFIG_SYSROOT_DIR="$tools"
  export PKG_CONFIG_LIBDIR="$tools/usr/lib/x86_64-linux-gnu/pkgconfig:$tools/usr/share/pkgconfig"
  cd php-8.6.0
  ./configure --prefix="$prefix" --disable-all --enable-cli --disable-cgi --disable-phpdbg \
    --enable-session --enable-filter --enable-ctype --enable-tokenizer \
    --enable-fileinfo --enable-pdo --enable-mysqlnd --with-pdo-mysql=mysqlnd \
    --enable-mbstring --with-openssl --with-password-argon2
  make -j4
  make install
)
```

Đăng ký cần Argon2id cho mật khẩu Unicode vượt 72 byte. Với toolchain Debian/Ubuntu có sẵn, cài thêm `libargon2-dev` (kéo theo `libargon2-1`) rồi build lại PHP với cờ trên trong thư mục source sạch. Có thể dùng patch 8.6.x khác đã xác minh nguồn, thay đúng tên source, checksum và prefix. Với sysroot riêng, giữ bản libargon2.so.1 trong prefix như trên để binary tìm được thư viện ngay cả khi thoát subshell build. Không thể bật tính năng thiếu trong binary bằng php.ini. Dừng server cũ, kiểm tra đúng binary rồi dùng chính binary đó chạy API và kiểm thử.

Đây là PHP CLI/dev server tối thiểu cho scope #3, không phải Apache/FPM deployment. Các extension yêu cầu được build vào binary, không thêm `extension=...` cho module đã static. JSON/hash/random thuộc core. `runtime/php.ini` đặt timezone, log lỗi, session và giới hạn upload; server public dùng HTTPS, cookie Secure và cấu hình production riêng. Không mở PHP built-in server ra mạng công cộng.

Nếu APT trả 404 vì metadata cũ, làm mới metadata riêng như trên; không dùng `--allow-unauthenticated`. Nếu vẫn không tải/build được, ghi gói/lỗi và nhờ quản trị máy cấp toolchain; không sửa version yêu cầu hoặc báo PHP/extensions đạt.

### Composer, thư và giới hạn của PHP tối thiểu

Bản build `--disable-all` ở mục 2 phục vụ T2. Chạy `php --ini` và `php -m` với chính tùy chọn `-c` của server nếu có. Nếu dùng extension động, giữ ini của bản cài và áp dụng các giá trị tương ứng trong [php.ini mẫu](../runtime/php.ini). Sao chép riêng file mẫu có thể làm mất extension.

Để cài PHPMailer từ lockfile, dùng Composer 2 với PHP 8.6.x có Phar, OpenSSL, mbstring, filter, ctype, hash, CA tin cậy và unzip hoặc zip. Có thể dùng CLI riêng cho Composer nếu binary tối thiểu thiếu Phar. Từ gốc repo, kiểm tra PHP của Composer bằng `composer -vvv --version` rồi chạy trong terminal chưa nạp secret.

```sh
php -r 'var_dump(extension_loaded("Phar"));'
cd final-api
composer install --no-dev --prefer-dist --no-interaction
composer check-platform-reqs --no-dev
cd ..
```

Kiểm tra lại các extension của tiến trình API ở mục 4. Server dùng vendor/autoload.php đã giải nén. Kiểm tra platform không chứng minh đã gửi thư. [SMTP](SMTP.md) mô tả TLS và các biến riêng của PHP. Không tắt xác minh chứng chỉ để xử lý lỗi CA.

Dev đã tích hợp #61 và #63. T2 dùng tài khoản seed, không cần gửi thư. Trên dev đầy đủ, kiểm tra Argon2id với chính PHP chạy API, kể cả khi Composer dùng CLI khác. Kiểm tra bằng `php -r 'var_dump(password_algos(), defined("PASSWORD_ARGON2ID"));'`. Binary chỉ có 2y vẫn chạy T2 với seed bcrypt. Dùng chính CLI phục vụ API để kiểm tra capability sau mỗi lần thay binary.

## 3. MySQL 8.4 sandbox, không đụng DB đang dùng

Đã có MySQL 8.4 hợp lệ thì giữ nguyên, dùng account được cấp và lệnh kiểm tra ở mục 4. Chỉ tạo sandbox mới nếu cần. **không trỏ lệnh initialize vào datadir có sẵn**. Không chạy schema/seed ở #3.

```bash
(
  set -eu
  mkdir -p "$HOME/.local/opt"
  name=mysql-8.4.13.1-linux-glibc2.28-x86_64-minimal
  m="$HOME/.local/opt/$name"
  state="$HOME/.local/share/web-library/mysql-8.4"
  test ! -e "$m"
  test ! -e "$state"
  work=$(mktemp -d)
  cd "$work"
  curl -fSL "https://dev.mysql.com/get/Downloads/MySQL-8.4/$name.tar.xz" -o "$name.tar.xz"
  # MD5 công bố trên trang tải HTTPS; đây không phải xác minh chữ ký GPG.
  printf '3cddbb125559af4e109c3203cc9e549c  %s.tar.xz\n' "$name" | md5sum -c -
  tar -xJf "$name.tar.xz" -C "$HOME/.local/opt"
  apt-get download libaio1t64 libncurses6 libtinfo6
  mkdir -p "$m/local-libs"
  for package in *.deb; do dpkg-deb -x "$package" "$m/local-libs"; done
  # Chỉ Ubuntu x86_64: ABI time64 giữ layout 64-bit, alias SONAME chỉ ở bản cài này.
  # Không tạo alias trong /usr/lib hoặc áp dụng công thức này cho máy 32-bit.
  ln -s libaio.so.1t64.0.2 "$m/local-libs/usr/lib/x86_64-linux-gnu/libaio.so.1"
  mkdir -p "$state"
  chmod 700 "$HOME/.local/share/web-library" "$state"
  LD_LIBRARY_PATH="$m/local-libs/usr/lib/x86_64-linux-gnu" \
    "$m/bin/mysqld" --no-defaults --initialize-insecure \
    --basedir="$m" --datadir="$state/data" --log-error="$state/init.log"
)
```

Sandbox `--initialize-insecure` có root chưa đặt mật khẩu, **chỉ dùng Unix socket trong thư mục 0700 thuộc user hiện tại**, với `skip-networking` và MySQL X tắt trong cấu hình đi kèm. Không expose TCP, không dùng account root này cho ứng dụng/deployment. Khi chạy ứng dụng, dùng account app ít quyền và secret ngoài source. Nếu cần DB TCP/remote, quản trị máy phải cấu hình account/mật khẩu/TLS trước, không bỏ `skip-networking` của sandbox.

Chạy từ root repo trong terminal riêng:

```bash
(
  set -eu
  . runtime/env.sh.example
  m="$WEB_LIBRARY_MYSQL_HOME"
  s="$WEB_LIBRARY_MYSQL_STATE"
  LD_LIBRARY_PATH="$m/local-libs/usr/lib/x86_64-linux-gnu" \
    "$m/bin/mysqld" --defaults-file="$PWD/runtime/mysql-local.cnf" \
    --basedir="$m" --datadir="$s/data" --socket="$s/mysql.sock" \
    --pid-file="$s/mysql.pid" --log-error="$s/server.log"
)
```

Dừng bằng Ctrl-C trong terminal đó hoặc `mysqladmin --no-defaults --socket=... -u root shutdown` với cùng library path. Không thêm service khởi động cùng máy trong #3.

## 4. Kiểm tra trước khi chạy

Từ gốc repo, dùng terminal đã chọn PHP. Trên PowerShell dùng npm.cmd nếu cần.

```sh
php -v
php --ini
php -m
php -r 'foreach (["pdo_mysql","mbstring","fileinfo","openssl","session","filter","ctype","tokenizer","mysqlnd"] as $m) { if (!extension_loaded($m)) { echo $m," missing",PHP_EOL; exit(1); } } echo date_default_timezone_get(),PHP_EOL;'
node -v
npm -v
mysql --version
```

Lệnh PHP có dấu nháy kép bên trong dùng Bash hoặc PowerShell 7.3+ với chế độ truyền đối số chuẩn. Trên Windows PowerShell 5.1, dùng `php -m` để đối chiếu danh sách trên và `php -i | Select-String 'Default timezone'`. Không chia sẻ toàn bộ đầu ra php -i vì có thể chứa biến môi trường.

Cần PHP 8.6.x, timezone Asia/Ho_Chi_Minh, Node 26.x và client MySQL 8.4. Với sandbox mục 3, thay `mysql --version` bằng lệnh dưới trong Bash. Giữ biến m và s cho bước nạp DB.

```bash
m="$HOME/.local/opt/mysql-8.4.13.1-linux-glibc2.28-x86_64-minimal"
s="$HOME/.local/share/web-library/mysql-8.4"
LD_LIBRARY_PATH="$m/local-libs/usr/lib/x86_64-linux-gnu" "$m/bin/mysql" --version
```

Kiểm tra đầy đủ bản Linux mục 1–3 trong subshell riêng. Root chỉ dùng đối chiếu sandbox socket lúc khởi tạo. API phải dùng tài khoản riêng.

```bash
(
  set -eu
  . runtime/env.sh.example
  php -v
  php --ini
  php -r 'var_dump(password_algos(), defined("PASSWORD_ARGON2ID"));'
  php -c runtime/php.ini final-api/tests/registration_password.php
  php -m
  php -r 'foreach (["pdo_mysql","mbstring","fileinfo","openssl","session"] as $m) { if (!extension_loaded($m)) { fwrite(STDERR, "$m missing\n"); exit(1); } } echo date_default_timezone_get(), "\n";'
  node -v
  npm -v
  m="$WEB_LIBRARY_MYSQL_HOME"
  s="$WEB_LIBRARY_MYSQL_STATE"
  LD_LIBRARY_PATH="$m/local-libs/usr/lib/x86_64-linux-gnu" "$m/bin/mysql" --version
  LD_LIBRARY_PATH="$m/local-libs/usr/lib/x86_64-linux-gnu" \
    "$m/bin/mysql" --no-defaults --socket="$s/mysql.sock" -u root \
    -e 'SELECT VERSION(), @@time_zone, @@skip_networking; SELECT 1;'
  php -r '$socket = getenv("WEB_LIBRARY_MYSQL_STATE") . "/mysql.sock"; $db = new PDO("mysql:unix_socket=$socket;charset=utf8mb4", "root", "", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); echo "PDO SELECT ", $db->query("SELECT 1")->fetchColumn(), "\n";'
)
```

Tiếp tục theo [hướng dẫn DB và PHP](../final-api/README.md) để kiểm tra phiên bản server, timezone và PDO bằng tài khoản ứng dụng. Sau đó chạy [Vue từ lockfile](../README.md). Không phục vụ HTTP từ docs/final-api.

## 5. Phạm vi kiểm chứng

[Workflow CI](../.github/workflows/ci.yml) lint PHP, chạy npm ci/test/build và nhập schema/seed trên MySQL riêng. Tài khoản chỉ đọc của [DB smoke](../scripts/ci/db-smoke.php) không đủ cho đăng nhập bạn đọc vì Auth cập nhật last_login. Xem [bằng chứng theo máy, checklist và demo](T2.md) và [baseline ngày 14/12](../README.md).

Tại `53abfab`, CI dùng MySQL 8.4 riêng cho từng job. Script schema/seed có DROP/TRUNCATE, chỉ chạy trên DB thử mới. Từ gốc repo, sau khi chọn đúng PHP và đặt biến như [hướng dẫn API](../final-api/README.md), có thể chạy từng nhóm sau.

| Kiểm tra | Lệnh | Tài khoản trên DB thử |
|---|---|---|
| Schema, seed, PDO, API | `php scripts/ci/db-smoke.php` | Chỉ SELECT trên DB thử. Script kiểm tra và từ chối quyền ghi. |
| Model lịch sử | `php final-api/tests/ledger_history.php` | Cùng tài khoản chỉ đọc |
| HTTP lịch sử | `php final-api/tests/ledger_history_http.php` | Đổi DB_USER và DB_PASSWORD sang tài khoản có SELECT và UPDATE(last_login) trên users như CI. Cần đọc cả các bảng lịch sử. |
| Tạo thể loại #48 ngoài CI | `php final-api/tests/category_create.php` | Đặt WEB017_TEST_DSN, WEB017_TEST_USER và WEB017_TEST_PASSWORD cho DB dùng một lần. Cần SELECT và INSERT trên categories. |
| Model thể loại ngoài CI | `php final-api/tests/categories.php` | Dùng riêng WEB016_TEST_* theo [README API](../final-api/README.md). |

CI chạy kiểm tra Argon2id và validate/create Unicode với SMTP tắt trên DB library_web014_test riêng (chỉ cấp SELECT, INSERT, UPDATE, DELETE trên users cho tài khoản đăng ký). CI kiểm tra PHP syntax, protocol tests/build Vue, cấu trúc schema, seed tổng hợp, helper PDO/API, model lịch sử mượn và HTTP auth/filter của lịch sử với dữ liệu tổng hợp. Đây không phải nghiệm thu UI trình duyệt hoặc toàn bộ luồng nghiệp vụ Vue → PHP → MySQL. Check GitHub chỉ được dùng cho branch protection sau khi đã chạy trên PR, xác minh tên check thực tế và được người có quyền cập nhật ruleset.

HTTP test tự mở PHP con ở cổng loopback tạm với `-c runtime/php.ini`. Kiểm tra extension dưới cấu hình này trước. Với socket riêng, cờ `-d` của tiến trình cha không truyền xuống con. Dùng thư mục ini tạm ngoài repo chứa một file .ini đặt `pdo_mysql.default_socket` và `session.save_path` theo đường dẫn tuyệt đối. Bổ sung thư mục vào PHP_INI_SCAN_DIR cho phiên test, giữ các đường dẫn quét extension hiện có. Kiểm tra bằng `php -c runtime/php.ini --ini`. Khôi phục môi trường sau test. Nếu thiếu DLL hoặc extension, dừng và dùng runtime phù hợp.

CI kiểm tra protocol Vue và API, cần chạy riêng demo trình duyệt. Chỉ cập nhật required checks khi đã xác minh tên check thật và có quyền. Giữ frontend/API cùng hostname để gửi cookie SameSite=Lax. Giữ nguyên starter trong docs/final-api.

## 6. Xác nhận từng máy

Ghi OS, phiên bản, extension, kết nối và blocker cho từng người theo mục 4. Tái sử dụng xác nhận còn hiệu lực. Kết quả Codex Linux không xác nhận Windows native hoặc máy Đức. Dùng lockfile đã commit và tuân thủ [quy tắc review, merge và hậu kiểm](../AGENTS.md).
