# 메타모션 설치 및 배포

PHP에서 PDO MySQL 확장을 활성화하고 MySQL 또는 MariaDB를 준비합니다. 공개 환경은 HTTPS로 서비스합니다.

Apache 2.4에서는 `mod_rewrite`를 활성화하고 프로젝트 웹 루트에서 `AllowOverride FileInfo AuthConfig Indexes` 또는 이에 해당하는 호스팅 설정을 허용합니다. 이렇게 하면 제공된 `.htaccess`의 URL 처리와 접근 제한이 적용됩니다.

## 1. 새 데이터베이스 만들기

1. 호스팅 제어판 또는 로컬 MySQL에서 `utf8mb4` 데이터베이스를 만듭니다.
2. phpMyAdmin에서 해당 데이터베이스를 선택하고 **가져오기**에서 [init.sql](init.sql)을 실행합니다. 현재 API가 사용하는 11개 테이블과 한국어·영어·중국어 컬럼을 생성합니다.
3. 애플리케이션용 DB 계정에는 이 데이터베이스에 대한 `SELECT`, `INSERT`, `UPDATE`, `DELETE` 권한을 부여합니다. 스키마를 설치하는 데 사용한 계정과 애플리케이션 계정을 분리할 수 있습니다.

이미 운영 중인 DB는 먼저 백업합니다. `init.sql`은 기존 데이터와 테이블 정의를 유지하며, 구버전 스키마를 업그레이드하지 않습니다. 구버전 설치라면 백업을 별도 DB에 복구해 언어별 컬럼과 `section_images.section_key` 고유 키를 먼저 확인하세요.

## 2. PHP에 DB 연결 정보 설정하기

### FastComet 서버 내부 DB

1. cPanel **Databases → Manage My Databases**에서 기존 운영 DB 이름과 해당 DB에 연결된 사용자의 전체 이름을 확인합니다. 호스트는 서버 내부 MySQL 기본값인 `localhost`를 사용합니다.
2. 기존 `public_html/config.php`를 웹 루트 밖에 백업한 뒤 새 [config.php](config.php)를 올립니다. cPanel **File Manager**에서 운영 서버의 사본을 열고 `$fastCometDatabase`의 `enabled`를 `true`로 바꾼 후 `DB_NAME`, `DB_USER`, `DB_PASS`에 현재 운영 DB 값을 입력합니다. `DB_PASS`의 `null`은 작은따옴표로 감싼 문자열로 바꿉니다. 비밀번호에 작은따옴표나 역슬래시가 포함되어 있으면 각각 `\'`, `\\`로 표기합니다.
3. 브라우저에서 사이트의 `api.php?type=hero&lang=cn`을 열고 JSON 응답이 오는지 확인합니다. 기존 운영 DB를 연결하는 작업에는 DB 초기화가 필요하지 않습니다.

FastComet 설정을 활성화하면 운영 서버의 `config.php` 값만 사용합니다. 비밀번호가 들어 있는 운영 사본은 서버에서만 관리하고 이후 배포 시 보존하세요. 저장소의 사본은 빈 값으로 유지합니다. 기존 `.env.metamotion-db.json`은 새 코드가 사용하지 않으므로, 운영 연결을 확인한 뒤 정리할 수 있습니다.

### 환경 변수 사용

다음 값을 웹 서버의 PHP 실행 환경에 지정합니다. 터미널에서 관리자 CLI를 실행할 때도 같은 값을 전달합니다.

| 환경 변수 | 값 |
| --- | --- |
| `DB_HOST` | DB 호스트. 생략하면 `localhost` |
| `DB_PORT` | DB 포트. 생략하면 `3306` |
| `DB_NAME` | 선택한 DB 이름 |
| `DB_USER` | 애플리케이션 DB 계정 |
| `DB_PASS` | DB 비밀번호. 격리된 로컬 DB에 한해 비밀번호가 없다면 빈 값으로 지정 |

호스팅에서는 PHP-FPM 풀이나 호스팅 패널의 환경 변수 설정을 사용합니다. 로컬 XAMPP의 Apache에서는 프로젝트 디렉터리를 대상으로 서버 설정 파일에 `SetEnv`를 지정하고 Apache를 다시 시작할 수 있습니다. 값이 적용되는 범위를 프로젝트로 제한하고, 설정 파일은 웹 루트 바깥에 둡니다. phpMyAdmin을 실행하는 프로세스와 PowerShell에서 실행한 PHP CLI는 서로 다른 환경을 사용할 수 있습니다.

이전 소스에 들어 있던 비밀번호를 사용 중이면 DB와 관리자 비밀번호를 교체하세요. 비밀번호가 포함된 운영 설정은 배포 ZIP과 Git 저장소에서 제외합니다.

## 3. 관리자 계정 만들기

새 DB에는 관리자 계정이 없습니다. [create_admin.php](create_admin.php)를 저장소에서 CLI로 실행합니다. 비밀번호는 12~72바이트이며, 입력한 값은 CLI 실행 동안 환경 변수로 전달합니다.

Windows PowerShell 예시

```powershell
$metaMotionAdmin = Read-Host '관리자 이메일'
$metaMotionPassword = Get-Credential -UserName $metaMotionAdmin -Message '새 관리자 비밀번호 입력'
try {
    $env:METAMOTION_ADMIN_PASSWORD = $metaMotionPassword.GetNetworkCredential().Password
    php create_admin.php $metaMotionAdmin
} finally {
    Remove-Item Env:METAMOTION_ADMIN_PASSWORD -ErrorAction SilentlyContinue
}
```

PHP가 PATH에 없는 XAMPP에서는 예시의 `php`를 `& 'C:\xampp\php\php.exe'`로 바꿉니다. 기존 계정의 비밀번호를 바꾸려면 관리자 이메일 뒤에 `--reset-password`를 추가합니다.

## 4. 애플리케이션 배포하기

웹 루트에는 아래 실행 파일과 정적 리소스만 배치합니다.

- `index.html`, `index_en.html`, `index_cn.html`과 `assets/`
- 언어별 약관·개인정보 페이지인 `info01_*.html`, `info02_*.html`과 `info01_en_files/`, `info02_en_files/`
- `admin.html`, `api.php`, `auth.php`, `upload.php`, `config.php`, `.htaccess`

SQL, 관리자 생성 CLI, 환경 변수 파일, 테스트·진단 PHP, Git 메타데이터는 웹 루트 바깥에 둡니다. 이전 배포에 들어 있던 테스트·진단 파일도 웹 루트 바깥으로 옮깁니다. `uploads/`에는 PHP 프로세스의 쓰기 권한을 부여합니다. 기존 업로드 디렉터리는 보존합니다.

### 로컬 XAMPP

1. [XAMPP로_복사.bat](XAMPP로_복사.bat)을 실행합니다. 파일을 `C:\xampp\htdocs\metamotion`으로 덮어쓰되, 기존 업로드나 배포 폴더를 삭제하지 않습니다.
2. 기존 `config.php`가 새 버전과 다르면 복사 전에 멈춥니다. DB 설정을 환경 변수로 옮긴 후 기존 파일을 웹 루트 바깥에 보관하고 다시 실행하세요. 기존 `.htaccess`는 보존하므로 새 파일에 포함된 규칙을 비교해 반영하세요.
3. XAMPP에서 Apache와 MySQL을 시작하고 `http://localhost/metamotion/index.html`을 엽니다. 관리자 페이지는 `http://localhost/metamotion/admin.html`입니다.

## 5. 콘텐츠 입력 및 확인

1. `admin.html`에 새 관리자 계정으로 로그인합니다.
2. 히어로 텍스트 및 통계, 히어로 슬라이드, Step Master, 섹션 이미지의 콘텐츠를 한국어·영어·중국어로 입력합니다. 새 DB의 CMS 콘텐츠와 업로드는 비어 있으므로 이번 배포에 사용할 자료를 추가합니다.
3. 홈페이지 세 언어와 모바일 메뉴를 확인합니다. 각 언어의 `api.php?type=hero&lang=ko` 요청에서 `lang`을 `ko`, `en`, `cn`으로 바꿔 JSON 응답을 확인할 수 있습니다.
4. DB 연결 오류는 PHP 서버 로그 및 웹과 CLI 각각의 환경 변수 설정을 확인합니다. 업로드 실패는 `uploads/` 쓰기 권한과 PHP 업로드 크기 제한을 확인합니다.
5. 기존 DB와 함께 다른 문서 루트로 옮길 때는 운영 `uploads/`의 파일도 백업에서 복사합니다. `hero`, `solution`, `sections` API가 반환하는 `image_url`을 브라우저에서 열어 파일이 제공되는지 확인하세요.
