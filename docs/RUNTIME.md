# Cài và kiểm tra runtime — WEB-003

Yêu cầu gốc: [phân công](assigne_list.md), [architecture](design/ARCHITECTURE.md), [issue #3](https://github.com/nguyenthihuyenlinh236/mat3542_library_team_8_no_4/issues/3). Không sửa tài liệu giảng viên hoặc tự hạ phiên bản khi cài thất bại.

## Nguồn và phạm vi

- [PHP release JSON](https://www.php.net/releases/index.php?json&version=8.6.0): PHP 8.6.0, source tar.xz và SHA-256. [Hướng dẫn PHP Debian/Ubuntu](https://www.php.net/manual/en/install.unix.debian.php) phân biệt gói distro với bản upstream.
- [Node release index](https://nodejs.org/dist/index.json) xác nhận v26.14.0 là LTS Lithium, kèm npm 11.21.3; [checksum upstream](https://nodejs.org/dist/v26.14.0/SHASUMS256.txt). Chọn mốc trong assignment, không dùng Node 24 đang có sẵn để báo đạt Node 26.
- [Vue quick start](https://vuejs.org/guide/quick-start.html), [metadata Vue 3.5.47](https://registry.npmjs.org/vue/3.5.47). Vue là dependency của dự án #6, không phải CLI phải cài global. Không chạy create-vue hoặc tạo manifest/lockfile trong #3.
- [MySQL 8.4 Linux generic](https://dev.mysql.com/downloads/mysql/8.4.html?os=2), [cài binary](https://dev.mysql.com/doc/refman/8.4/en/binary-installation.html), [cài gói Debian](https://dev.mysql.com/doc/refman/8.4/en/linux-installation-debian.html). Dùng MySQL Community 8.4 LTS thật, không thay bằng MariaDB.

Các lệnh user-local dưới đây dành riêng cho **Ubuntu 26.04 x86_64/glibc (kể cả WSL2)**, chạy bằng user thường. Kiểm tra `cat /etc/os-release; uname -m` trước. Máy khác chọn đúng installer/architecture từ nguồn trên; không dùng tar Linux x64 trên Windows native, ARM hoặc musl.

Không sửa `/etc`, shell profile, Node mặc định, datadir DB sẵn có hay tài liệu trong `docs/final-api/`. Binaries, compiler và dữ liệu nằm ngoài repo dưới `$HOME/.local/opt` và `$HOME/.local/share/web-library`. Lệnh có guard dừng nếu đích đã tồn tại: đối chiếu bản cài hiện có, không xóa/ghi đè để chạy lại.

## 1. Node/npm user-local

Tại root repo, tải bản mốc và đối chiếu SHA-256 từ upstream, sau đó chỉ thay PATH trong subshell ở mục 4:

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

## 3. MySQL 8.4 sandbox, không đụng DB đang dùng

Đã có MySQL 8.4 hợp lệ thì giữ nguyên, dùng account được cấp và lệnh kiểm tra ở mục 4. Chỉ tạo sandbox mới nếu cần; **không trỏ lệnh initialize vào datadir có sẵn**. Không chạy schema/seed ở #3.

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

Sandbox `--initialize-insecure` có root chưa đặt mật khẩu, **chỉ dùng Unix socket trong thư mục 0700 thuộc user hiện tại**, với `skip-networking` và MySQL X tắt trong cấu hình đi kèm. Không expose TCP, không dùng account root này cho ứng dụng/deployment. Khi #4/#5 có schema/config, dùng account app ít quyền và secret ngoài source. Nếu cần DB TCP/remote, quản trị máy phải cấu hình account/mật khẩu/TLS trước, không bỏ `skip-networking` của sandbox.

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

## 4. Kiểm tra và chạy

Từ root repo, dùng subshell để giữ PATH/PHPRC cũ khi thoát:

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

Socket smoke chỉ xác minh server/PDO và timezone, không chứng minh schema, quyền app, login hoặc nghiệp vụ đã tích hợp. Với DB được cấp riêng, dùng `mysql -h HOST -P PORT -u USER -p` để nhập mật khẩu kín, không viết `-pPASSWORD`, không paste file secret/DSN vào log hoặc issue.

Nhánh `dev` hiện có `final-frontend/package.json`/`package-lock.json`, PHP foundation ở `final-api/` và schema/seed ở `database/`. Chạy frontend bằng Node 26 từ root repo:

```powershell
Push-Location final-frontend
npm ci
npm test
npm run build
Pop-Location
```

PHP lint và kiểm thử DB/API được chạy bởi workflow CI ở `../.github/workflows/ci.yml`. Workflow nạp schema/seed vào MySQL 8.4 service riêng của job; smoke và model test dùng tài khoản chỉ có quyền SELECT. HTTP auth test dùng tài khoản riêng có SELECT và chỉ được UPDATE cột `users.last_login`. Không thay DB service bằng DB cá nhân/production; `schema.sql` và `seed.sql` có lệnh DROP/TRUNCATE.

CI chạy kiểm tra Argon2id và validate/create Unicode với SMTP tắt trên DB library_web014_test riêng (chỉ cấp SELECT, INSERT, UPDATE, DELETE trên users cho tài khoản đăng ký). CI kiểm tra PHP syntax, protocol tests/build Vue, cấu trúc schema, seed tổng hợp, helper PDO/API, model lịch sử mượn và HTTP auth/filter của lịch sử với dữ liệu tổng hợp. Đây không phải nghiệm thu UI trình duyệt hoặc toàn bộ luồng nghiệp vụ Vue → PHP → MySQL. Check GitHub chỉ được dùng cho branch protection sau khi đã chạy trên PR, xác minh tên check thực tế và được người có quyền cập nhật ruleset.

Có thể chạy ứng dụng cục bộ bằng `php -c runtime/php.ini -S 127.0.0.1:8000 -t final-api` từ root repo sau khi cấu hình DB qua biến môi trường được bảo vệ. Dùng cùng hostname cho frontend/API, không trộn `localhost` và `127.0.0.1` với cookie SameSite=Lax. Không sửa starter trong `docs/final-api/`.

## 5. Xác nhận từng máy

Bảng phiên bản/kết quả môi trường Codex ở [README](../README.md). Linh, Chung và Đức phải tự chạy mục 4 trên máy mình, ghi OS, phiên bản, extension, kết quả kết nối và blocker; chưa có xác nhận thì ghi **chưa xác minh**, không suy từ Codex sang máy thành viên. Không tạo lockfile giả. Đức review phần runtime của Chung; chỉ leader có quyền quyết định merge, kiểm chứng sau merge trước DONE.
