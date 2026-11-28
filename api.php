<?php
require_once 'config.php';

// 캐시 방지 헤더
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('Content-Type: application/json; charset=utf-8');

// 허용 도메인 화이트리스트
$allowedOrigins = [
    'https://metamotion.io',
    'https://www.metamotion.io',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

// OPTIONS 요청 처리
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 인증 확인 함수
function checkAuth() {
    if (!isset($_SESSION['admin_id'])) {
        http_response_code(401);
        echo json_encode(['error' => '인증이 필요합니다.']);
        exit;
    }
}

// 언어 파라미터 검증 함수
function validateLanguage($lang) {
    return in_array($lang, ['ko', 'en', 'cn']) ? $lang : 'ko'; // 기본값은 한국어
}

const CMS_CARD_SECTIONS = [
    'avatar' => 'tech_avatar_bg',
    'content' => 'tech_content_bg',
    'saas' => 'tech_saas_bg',
];
const CMS_FIELDS = [
    'title_ko', 'title_en', 'title_cn',
    'description_ko', 'description_en', 'description_cn',
    'image_url_ko', 'image_url_en', 'image_url_cn',
];
const STEPMASTER_FIELDS = ['title_ko', 'title_en', 'title_cn', 'desc_ko', 'desc_en', 'desc_cn'];

function readCmsFields($item, array $columns) {
    if (!is_array($item)) {
        return null;
    }
    $fields = [];
    foreach ($columns as $column) {
        $value = $item[$column] ?? null;
        if (!is_string($value) || strlen($value) > 65535 ||
            (strpos($column, 'title_') === 0 && !preg_match('/\A.{0,255}\z/su', $value))) {
            return null;
        }
        $fields[$column] = $value;
    }
    return $fields;
}

function cmsBadRequest($message) {
    http_response_code(400);
    echo json_encode(['error' => $message]);
    exit;
}

function readCmsCard($card) {
    $type = $card['type'] ?? null;
    if (!is_string($type) || !isset(CMS_CARD_SECTIONS[$type])) {
        cmsBadRequest('올바른 카드 종류가 필요합니다.');
    }
    $id = $card['id'] ?? null;
    if ($id !== null) {
        if (!is_int($id) && !is_string($id)) {
            cmsBadRequest('올바른 카드 ID가 필요합니다.');
        }
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            cmsBadRequest('올바른 카드 ID가 필요합니다.');
        }
    }
    $fields = readCmsFields($card['item'] ?? null, CMS_FIELDS);
    if ($fields === null) {
        cmsBadRequest('카드 데이터를 확인하세요. 제목은 255자까지 입력할 수 있습니다.');
    }
    return [$type, $id, $fields];
}

function upsertCmsSection(PDO $pdo, $key, array $fields) {
    $latest = $pdo->prepare('SELECT id FROM section_images WHERE section_key = ? ORDER BY id DESC LIMIT 1 FOR UPDATE');
    $latest->execute([$key]);
    $id = $latest->fetchColumn();
    if (!$fields) {
        return;
    }
    if ($id !== false) {
        $assignments = implode(' = ?, ', array_keys($fields)) . ' = ?';
        $stmt = $pdo->prepare("UPDATE section_images SET {$assignments} WHERE id = ?");
        $stmt->execute(array_merge(array_values($fields), [$id]));
        return;
    }

    $columns = implode(', ', CMS_FIELDS);
    $updates = [];
    $values = [$key];
    foreach (CMS_FIELDS as $column) {
        $values[] = $fields[$column] ?? '';
        if (array_key_exists($column, $fields)) {
            $updates[] = "{$column} = VALUES({$column})";
        }
    }
    $assignments = implode(', ', $updates);
    $stmt = $pdo->prepare("INSERT INTO section_images (section_key, {$columns})
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE {$assignments}");
    $stmt->execute($values);
}

function saveCmsCard(PDO $pdo, $type, $id, array $fields) {
    // $type은 readCmsCard에서 고정된 세 종류로 검증된다.
    $table = $type . '_slides';
    $firstId = $pdo->query("SELECT id FROM {$table} ORDER BY slide_order, id LIMIT 1 FOR UPDATE")->fetchColumn();
    if (($firstId === false ? null : (int) $firstId) !== $id) {
        throw new DomainException('카드가 변경되었습니다. 새로고침 후 다시 시도하세요.');
    }
    $values = array_values($fields);
    if ($id === null) {
        $columns = implode(', ', CMS_FIELDS);
        $stmt = $pdo->prepare("INSERT INTO {$table} (slide_order, {$columns}) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    } else {
        $assignments = implode(' = ?, ', CMS_FIELDS) . ' = ?';
        $stmt = $pdo->prepare("UPDATE {$table} SET {$assignments} WHERE id = ?");
        $values[] = $id;
    }
    $stmt->execute($values);
}

function insertCmsSlideList(PDO $pdo, $table, array $slides) {
    $columns = implode(', ', CMS_FIELDS);
    $stmt = $pdo->prepare("INSERT INTO {$table} (slide_order, {$columns}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($slides as $i => $slide) {
        $stmt->execute(array_merge([$i + 1], array_values($slide)));
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$type = $_GET['type'] ?? '';
$action = $_GET['action'] ?? '';
$lang = validateLanguage($_GET['lang'] ?? 'ko');

try {
    $pdo = getDBConnection();

    if ($method === 'POST' && $action === 'save_item' && is_string($type) && isset(CMS_CARD_SECTIONS[$type])) {
        checkAuth();
        $data = json_decode(file_get_contents('php://input'), true);
        [$cardType, $id, $fields] = readCmsCard([
            'type' => $type,
            'id' => $data['id'] ?? null,
            'item' => $data['item'] ?? null,
        ]);
        $publish = $data['publish'] ?? null;
        $textColumns = array_slice(CMS_FIELDS, 0, 6);
        if (!is_array($publish)) {
            cmsBadRequest('공개할 카드 필드를 확인하세요.');
        }
        $publishedFields = [];
        foreach ($publish as $column) {
            if (!in_array($column, $textColumns, true)) {
                cmsBadRequest('공개할 카드 필드를 확인하세요.');
            }
            $publishedFields[$column] = $fields[$column];
        }

        $pdo->beginTransaction();
        try {
            upsertCmsSection($pdo, CMS_CARD_SECTIONS[$cardType], $publishedFields);
            saveCmsCard($pdo, $cardType, $id, $fields);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        echo json_encode(['success' => true]);
        exit;
    }

    if ($method === 'POST' && $type === 'sections' && $action === 'save_all') {
        checkAuth();
        $data = json_decode(file_get_contents('php://input'), true);
        $sectionItems = $data['sections'] ?? null;
        $solutionItems = $data['solutions'] ?? null;
        $cardItems = $data['cards'] ?? null;
        if (!is_array($sectionItems) || !$sectionItems || !is_array($solutionItems) || !$solutionItems || !is_array($cardItems)) {
            cmsBadRequest('섹션과 슬라이드 데이터를 확인하세요.');
        }
        $sections = [];
        foreach ($sectionItems as $section) {
            $key = $section['section_key'] ?? null;
            $fields = readCmsFields($section, CMS_FIELDS);
            if (!is_string($key) || $key === '' || $fields === null) {
                cmsBadRequest('섹션 데이터를 확인하세요. 제목은 255자까지 입력할 수 있습니다.');
            }
            $sections[$key] = $fields;
        }
        $solutions = [];
        foreach ($solutionItems as $slide) {
            $fields = readCmsFields($slide, CMS_FIELDS);
            if ($fields === null) {
                cmsBadRequest('STEP MASTER 슬라이드 데이터를 확인하세요. 제목은 255자까지 입력할 수 있습니다.');
            }
            $solutions[] = $fields;
        }
        $cards = [];
        foreach ($cardItems as $card) {
            [$cardType, $id, $fields] = readCmsCard($card);
            if (isset($cards[$cardType]) || !isset($sections[CMS_CARD_SECTIONS[$cardType]])) {
                cmsBadRequest('저장할 카드와 해당 섹션을 확인하세요.');
            }
            $cards[$cardType] = [$id, $fields];
        }

        $pdo->beginTransaction();
        try {
            foreach ($sections as $key => $fields) {
                upsertCmsSection($pdo, $key, $fields);
            }
            $pdo->exec('DELETE FROM solution_slides');
            insertCmsSlideList($pdo, 'solution_slides', $solutions);
            foreach ($cards as $cardType => [$id, $fields]) {
                saveCmsCard($pdo, $cardType, $id, $fields);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        echo json_encode(['success' => true]);
        exit;
    }

    // ── 갤러리 이미지 목록 ──────────────────────────────────────────
    if ($method === 'GET' && $type === 'gallery') {
        checkAuth();
        $uploadDir = 'uploads/';
        $protocol  = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host      = $_SERVER['HTTP_HOST'];
        $basePath  = rtrim(dirname($_SERVER['PHP_SELF']), '/');
        $baseUrl   = $protocol . '://' . $host . $basePath;
        $images    = [];
        if (is_dir($uploadDir)) {
            $exts = ['jpg','jpeg','png','gif','webp'];
            $files = scandir($uploadDir);
            rsort($files); // 최신순
            foreach ($files as $f) {
                if ($f === '.' || $f === '..') continue;
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                if (!in_array($ext, $exts)) continue;
                $images[] = [
                    'filename' => $f,
                    'url'      => $baseUrl . '/' . $uploadDir . $f,
                    'size'     => filesize($uploadDir . $f),
                    'mtime'    => filemtime($uploadDir . $f),
                ];
            }
        }
        echo json_encode(['images' => $images]);
        exit;
    }
    // ────────────────────────────────────────────────────────────────

    // Hero Slides 가져오기 (최대 3개) - 언어별
    if ($method === 'GET' && $type === 'hero') {
        $stmt = $pdo->prepare("
            SELECT
                id,
                slide_order,
                title_{$lang} as title,
                description_{$lang} as description,
                image_url_{$lang} as image_url,
                updated_at
            FROM hero_slides
            ORDER BY slide_order ASC
            LIMIT 3
        ");
        $stmt->execute();
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    // Solution Slides 가져오기 - 언어별
    if ($method === 'GET' && $type === 'solution') {
        $stmt = $pdo->prepare("
            SELECT
                id,
                slide_order,
                title_{$lang} as title,
                description_{$lang} as description,
                image_url_{$lang} as image_url,
                updated_at
            FROM solution_slides
            ORDER BY slide_order ASC
        ");
        $stmt->execute();
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    // Hero Slides 저장 (인증 필요, 최대 3개) - 양쪽 언어 모두 저장
    if ($method === 'POST' && $type === 'hero' && $action === 'save') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $slides = $data['slides'] ?? [];

        // 3개로 제한
        $slides = array_slice($slides, 0, 3);

        if (empty($slides)) {
            http_response_code(400);
            echo json_encode(['error' => '슬라이드 데이터가 없습니다.']);
            exit;
        }

        $pdo->beginTransaction();

        try {
            // 기존 데이터 삭제
            $pdo->exec("DELETE FROM hero_slides");

            // 새 데이터 삽입 (최대 3개, 양쪽 언어)
            $stmt = $pdo->prepare("
                INSERT INTO hero_slides (
                    slide_order,
                    title_ko, title_en, title_cn,
                    description_ko, description_en, description_cn,
                    image_url_ko, image_url_en, image_url_cn
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($slides as $index => $slide) {
                if ($index >= 3) break; // 추가 안전장치

                $stmt->execute([
                    $index + 1,
                    $slide['title_ko'] ?? '',
                    $slide['title_en'] ?? '',
                    $slide['title_cn'] ?? '',
                    $slide['description_ko'] ?? '',
                    $slide['description_en'] ?? '',
                    $slide['description_cn'] ?? '',
                    $slide['image_url_ko'] ?? '',
                    $slide['image_url_en'] ?? '',
                    $slide['image_url_cn'] ?? ''
                ]);
            }

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Hero Slides가 저장되었습니다.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        exit;
    }

    // Solution Slides 저장 (인증 필요) - 양쪽 언어 모두 저장
    if ($method === 'POST' && $type === 'solution' && $action === 'save') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $slides = $data['slides'] ?? [];

        if (empty($slides)) {
            http_response_code(400);
            echo json_encode(['error' => '슬라이드 데이터가 없습니다.']);
            exit;
        }

        $pdo->beginTransaction();

        try {
            // 기존 데이터 삭제
            $pdo->exec("DELETE FROM solution_slides");

            // 새 데이터 삽입 (양쪽 언어)
            $stmt = $pdo->prepare("
                INSERT INTO solution_slides (
                    slide_order,
                    title_ko, title_en, title_cn,
                    description_ko, description_en, description_cn,
                    image_url_ko, image_url_en, image_url_cn
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($slides as $index => $slide) {
                $stmt->execute([
                    $index + 1,
                    $slide['title_ko'] ?? '',
                    $slide['title_en'] ?? '',
                    $slide['title_cn'] ?? '',
                    $slide['description_ko'] ?? '',
                    $slide['description_en'] ?? '',
                    $slide['description_cn'] ?? '',
                    $slide['image_url_ko'] ?? '',
                    $slide['image_url_en'] ?? '',
                    $slide['image_url_cn'] ?? ''
                ]);
            }

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Solution Slides가 저장되었습니다.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        exit;
    }

    // Avatar Slides 저장 (인증 필요) - 3개 언어 모두 저장
    if ($method === 'POST' && $type === 'avatar' && $action === 'save') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $slides = $data['slides'] ?? [];

        if (empty($slides)) {
            http_response_code(400);
            echo json_encode(['error' => '슬라이드 데이터가 없습니다.']);
            exit;
        }

        $pdo->beginTransaction();

        try {
            // 기존 데이터 삭제
            $pdo->exec("DELETE FROM avatar_slides");

            // 새 데이터 삽입 (한국어 / 영어 / 중국어)
            $stmt = $pdo->prepare("
                INSERT INTO avatar_slides (
                    slide_order,
                    title_ko, title_en, title_cn,
                    description_ko, description_en, description_cn,
                    image_url_ko, image_url_en, image_url_cn
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($slides as $index => $slide) {
                $stmt->execute([
                    $index + 1,
                    $slide['title_ko'] ?? '',
                    $slide['title_en'] ?? '',
                    $slide['title_cn'] ?? '',
                    $slide['description_ko'] ?? '',
                    $slide['description_en'] ?? '',
                    $slide['description_cn'] ?? '',
                    $slide['image_url_ko'] ?? '',
                    $slide['image_url_en'] ?? '',
                    $slide['image_url_cn'] ?? ''
                ]);
            }

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Avatar Slides가 저장되었습니다.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        exit;
    }

    // Content Slides 저장 (인증 필요) - 3개 언어 모두 저장
    if ($method === 'POST' && $type === 'content' && $action === 'save') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $slides = $data['slides'] ?? [];

        if (empty($slides)) {
            http_response_code(400);
            echo json_encode(['error' => '슬라이드 데이터가 없습니다.']);
            exit;
        }

        $pdo->beginTransaction();

        try {
            // 기존 데이터 삭제
            $pdo->exec("DELETE FROM content_slides");

            // 새 데이터 삽입 (한국어 / 영어 / 중국어)
            $stmt = $pdo->prepare("
                INSERT INTO content_slides (
                    slide_order,
                    title_ko, title_en, title_cn,
                    description_ko, description_en, description_cn,
                    image_url_ko, image_url_en, image_url_cn
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($slides as $index => $slide) {
                $stmt->execute([
                    $index + 1,
                    $slide['title_ko'] ?? '',
                    $slide['title_en'] ?? '',
                    $slide['title_cn'] ?? '',
                    $slide['description_ko'] ?? '',
                    $slide['description_en'] ?? '',
                    $slide['description_cn'] ?? '',
                    $slide['image_url_ko'] ?? '',
                    $slide['image_url_en'] ?? '',
                    $slide['image_url_cn'] ?? ''
                ]);
            }

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Content Slides가 저장되었습니다.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        exit;
    }

    // SaaS Slides 저장 (인증 필요) - 3개 언어 모두 저장
    if ($method === 'POST' && $type === 'saas' && $action === 'save') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $slides = $data['slides'] ?? [];

        if (empty($slides)) {
            http_response_code(400);
            echo json_encode(['error' => '슬라이드 데이터가 없습니다.']);
            exit;
        }

        $pdo->beginTransaction();

        try {
            // 기존 데이터 삭제
            $pdo->exec("DELETE FROM saas_slides");

            // 새 데이터 삽입 (한국어 / 영어 / 중국어)
            $stmt = $pdo->prepare("
                INSERT INTO saas_slides (
                    slide_order,
                    title_ko, title_en, title_cn,
                    description_ko, description_en, description_cn,
                    image_url_ko, image_url_en, image_url_cn
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($slides as $index => $slide) {
                $stmt->execute([
                    $index + 1,
                    $slide['title_ko'] ?? '',
                    $slide['title_en'] ?? '',
                    $slide['title_cn'] ?? '',
                    $slide['description_ko'] ?? '',
                    $slide['description_en'] ?? '',
                    $slide['description_cn'] ?? '',
                    $slide['image_url_ko'] ?? '',
                    $slide['image_url_en'] ?? '',
                    $slide['image_url_cn'] ?? ''
                ]);
            }

            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'SaaS Slides가 저장되었습니다.']);
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
        exit;
    }

    // Hero Slide 업데이트 (인증 필요) - 양쪽 언어
    if ($method === 'PUT' && $type === 'hero') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $id = $data['id'] ?? 0;

        $stmt = $pdo->prepare("
            UPDATE hero_slides
            SET title_ko = ?, title_en = ?, title_cn = ?,
                description_ko = ?, description_en = ?, description_cn = ?,
                image_url_ko = ?, image_url_en = ?, image_url_cn = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $data['title_ko'] ?? '',
            $data['title_en'] ?? '',
            $data['title_cn'] ?? '',
            $data['description_ko'] ?? '',
            $data['description_en'] ?? '',
            $data['description_cn'] ?? '',
            $data['image_url_ko'] ?? '',
            $data['image_url_en'] ?? '',
            $data['image_url_cn'] ?? '',
            $id
        ]);

        echo json_encode(['success' => true, 'message' => '슬라이드가 업데이트되었습니다.']);
        exit;
    }

    // Solution Slide 업데이트 (인증 필요) - 양쪽 언어
    if ($method === 'PUT' && $type === 'solution') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $id = $data['id'] ?? 0;

        $stmt = $pdo->prepare("
            UPDATE solution_slides
            SET title_ko = ?, title_en = ?, title_cn = ?,
                description_ko = ?, description_en = ?, description_cn = ?,
                image_url_ko = ?, image_url_en = ?, image_url_cn = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $data['title_ko'] ?? '',
            $data['title_en'] ?? '',
            $data['title_cn'] ?? '',
            $data['description_ko'] ?? '',
            $data['description_en'] ?? '',
            $data['description_cn'] ?? '',
            $data['image_url_ko'] ?? '',
            $data['image_url_en'] ?? '',
            $data['image_url_cn'] ?? '',
            $id
        ]);

        echo json_encode(['success' => true, 'message' => '슬라이드가 업데이트되었습니다.']);
        exit;
    }

    // Avatar Slides 가져오기 - 언어별
    if ($method === 'GET' && $type === 'avatar') {
        $stmt = $pdo->prepare("
            SELECT
                id,
                slide_order,
                title_{$lang} as title,
                description_{$lang} as description,
                image_url_{$lang} as image_url,
                updated_at
            FROM avatar_slides
            ORDER BY slide_order ASC
        ");
        $stmt->execute();
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    // Content Slides 가져오기 - 언어별
    if ($method === 'GET' && $type === 'content') {
        $stmt = $pdo->prepare("
            SELECT
                id,
                slide_order,
                title_{$lang} as title,
                description_{$lang} as description,
                image_url_{$lang} as image_url,
                updated_at
            FROM content_slides
            ORDER BY slide_order ASC
        ");
        $stmt->execute();
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    // SaaS Slides 가져오기 - 언어별
    if ($method === 'GET' && $type === 'saas') {
        $stmt = $pdo->prepare("
            SELECT
                id,
                slide_order,
                title_{$lang} as title,
                description_{$lang} as description,
                image_url_{$lang} as image_url,
                updated_at
            FROM saas_slides
            ORDER BY slide_order ASC
        ");
        $stmt->execute();
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    // Section Images 가져오기 - 언어별 (최신 row만 반환)
    if ($method === 'GET' && $type === 'sections') {
        $stmt = $pdo->prepare("
            SELECT
                s.id,
                s.section_key,
                s.title_{$lang}       AS title,
                s.description_{$lang} AS description,
                s.image_url_{$lang}   AS image_url,
                s.updated_at
            FROM section_images s
            INNER JOIN (
                SELECT section_key, MAX(id) AS max_id
                FROM section_images
                GROUP BY section_key
            ) latest ON s.section_key = latest.section_key
                    AND s.id          = latest.max_id
            ORDER BY s.section_key ASC
        ");
        $stmt->execute();
        $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['sections' => $sections]);
        exit;
    }


    // Section Images 저장 (인증 필요)
    if ($method === 'POST' && $type === 'sections' && $action === 'save') {
        checkAuth();

        $data = json_decode(file_get_contents('php://input'), true);
        $sections = $data['sections'] ?? [];
        if (!is_array($sections) || !$sections) {
            cmsBadRequest('섹션 데이터가 없습니다.');
        }

        $pdo->beginTransaction();
        try {
            foreach ($sections as $section) {
                $fields = [];
                foreach (CMS_FIELDS as $column) {
                    $fields[$column] = $section[$column] ?? '';
                }
                upsertCmsSection($pdo, $section['section_key'] ?? '', $fields);
            }
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => '섹션 이미지가 저장되었습니다.']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        exit;
    }


    // 관리자용 - 모든 언어 데이터 가져오기
    if ($method === 'GET' && $type === 'hero_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM hero_slides ORDER BY slide_order ASC LIMIT 3");
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    if ($method === 'GET' && $type === 'solution_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM solution_slides ORDER BY slide_order ASC");
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    if ($method === 'GET' && $type === 'sections_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT s.* FROM section_images s INNER JOIN (
            SELECT section_key, MAX(id) AS id FROM section_images GROUP BY section_key
        ) latest ON s.id = latest.id ORDER BY s.section_key ASC");
        $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['sections' => $sections]);
        exit;
    }

    if ($method === 'GET' && $type === 'avatar_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM avatar_slides ORDER BY slide_order ASC, id ASC");
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    if ($method === 'GET' && $type === 'content_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM content_slides ORDER BY slide_order ASC, id ASC");
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }

    if ($method === 'GET' && $type === 'saas_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM saas_slides ORDER BY slide_order ASC, id ASC");
        $slides = $stmt->fetchAll();
        echo json_encode(['slides' => $slides]);
        exit;
    }


    // ── Step Master Features ────────────────────────────────────
    if ($method === 'GET' && $type === 'stepmaster_features') {
        $stmt = $pdo->prepare("SELECT feat_order, title_{$lang} as title, desc_{$lang} as description FROM stepmaster_features ORDER BY feat_order ASC");
        $stmt->execute();
        echo json_encode(['features' => $stmt->fetchAll()]);
        exit;
    }
    if ($method === 'GET' && $type === 'stepmaster_features_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM stepmaster_features ORDER BY feat_order ASC");
        echo json_encode(['features' => $stmt->fetchAll()]);
        exit;
    }
    if ($method === 'POST' && $type === 'stepmaster_features' && $action === 'save') {
        checkAuth();
        $data = json_decode(file_get_contents('php://input'), true);
        $features = $data['features'] ?? null;
        if (!is_array($features) || !$features || array_values($features) !== $features) {
            cmsBadRequest('저장할 STEP MASTER 특징 목록이 필요합니다.');
        }
        $rows = [];
        foreach ($features as $i => $feature) {
            $fields = readCmsFields($feature, STEPMASTER_FIELDS);
            if ($fields === null) {
                cmsBadRequest('STEP MASTER 특징을 확인하세요. 제목은 255자까지 입력할 수 있습니다.');
            }
            $rows[] = array_merge([$i + 1], array_values($fields));
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO stepmaster_features (feat_order,title_ko,title_en,title_cn,desc_ko,desc_en,desc_cn) VALUES (?,?,?,?,?,?,?)");
            $pdo->exec("DELETE FROM stepmaster_features");
            foreach ($rows as $row) {
                $stmt->execute($row);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        echo json_encode(['success' => true]);
        exit;
    }

    // ── Hero Text ───────────────────────────────────────────────
    if ($method === 'GET' && $type === 'hero_text') {
        $stmt = $pdo->prepare("SELECT badge_{$lang} as badge, title_{$lang} as title, description_{$lang} as description FROM hero_text LIMIT 1");
        $stmt->execute();
        echo json_encode(['text' => $stmt->fetch() ?: new stdClass()]);
        exit;
    }
    if ($method === 'GET' && $type === 'hero_text_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM hero_text LIMIT 1");
        echo json_encode(['text' => $stmt->fetch() ?: new stdClass()]);
        exit;
    }
    if ($method === 'POST' && $type === 'hero_text' && $action === 'save') {
        checkAuth();
        $d = json_decode(file_get_contents('php://input'), true);
        $pdo->beginTransaction();
        try {
            $pdo->exec("DELETE FROM hero_text");
            $stmt = $pdo->prepare("INSERT INTO hero_text (badge_ko,badge_en,badge_cn,title_ko,title_en,title_cn,description_ko,description_en,description_cn) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$d['badge_ko']??'',$d['badge_en']??'',$d['badge_cn']??'',$d['title_ko']??'',$d['title_en']??'',$d['title_cn']??'',$d['description_ko']??'',$d['description_en']??'',$d['description_cn']??'']);
            $pdo->commit();
            echo json_encode(['success'=>true,'message'=>'Hero 텍스트가 저장되었습니다.']);
        } catch(Exception $e) { $pdo->rollBack(); throw $e; }
        exit;
    }

    // ── Hero Stats ──────────────────────────────────────────────
    if ($method === 'GET' && $type === 'hero_stats') {
        $stmt = $pdo->prepare("SELECT stat_order,stat_value,stat_color,label_{$lang} as label FROM hero_stats ORDER BY stat_order ASC");
        $stmt->execute();
        echo json_encode(['stats' => $stmt->fetchAll()]);
        exit;
    }
    if ($method === 'GET' && $type === 'hero_stats_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM hero_stats ORDER BY stat_order ASC");
        echo json_encode(['stats' => $stmt->fetchAll()]);
        exit;
    }
    if ($method === 'POST' && $type === 'hero_stats' && $action === 'save') {
        checkAuth();
        $d = json_decode(file_get_contents('php://input'), true);
        $stats = $d['stats'] ?? [];
        $pdo->beginTransaction();
        try {
            $pdo->exec("DELETE FROM hero_stats");
            $stmt = $pdo->prepare("INSERT INTO hero_stats (stat_order,stat_value,stat_color,label_ko,label_en,label_cn) VALUES (?,?,?,?,?,?)");
            foreach ($stats as $i => $s) {
                $stmt->execute([$i+1,$s['stat_value']??'',$s['stat_color']??'slate',$s['label_ko']??'',$s['label_en']??'',$s['label_cn']??'']);
            }
            $pdo->commit();
            echo json_encode(['success'=>true,'message'=>'Hero 통계가 저장되었습니다.']);
        } catch(Exception $e) { $pdo->rollBack(); throw $e; }
        exit;
    }

    // ── Problem Slides ──────────────────────────────────────────
    if ($method === 'GET' && $type === 'problem') {
        $stmt = $pdo->prepare("SELECT id,slide_order,title_{$lang} as title,description_{$lang} as description,image_url_{$lang} as image_url,updated_at FROM problem_slides ORDER BY slide_order ASC");
        $stmt->execute();
        echo json_encode(['slides' => $stmt->fetchAll()]);
        exit;
    }
    if ($method === 'GET' && $type === 'problem_admin') {
        checkAuth();
        $stmt = $pdo->query("SELECT * FROM problem_slides ORDER BY slide_order ASC");
        echo json_encode(['slides' => $stmt->fetchAll()]);
        exit;
    }
    if ($method === 'POST' && $type === 'problem' && $action === 'save') {
        checkAuth();
        $d = json_decode(file_get_contents('php://input'), true);
        $slides = $d['slides'] ?? [];
        if (empty($slides)) { http_response_code(400); echo json_encode(['error'=>'슬라이드 데이터가 없습니다.']); exit; }
        $pdo->beginTransaction();
        try {
            $pdo->exec("DELETE FROM problem_slides");
            $stmt = $pdo->prepare("INSERT INTO problem_slides (slide_order,title_ko,title_en,title_cn,description_ko,description_en,description_cn,image_url_ko,image_url_en,image_url_cn) VALUES (?,?,?,?,?,?,?,?,?,?)");
            foreach ($slides as $i => $s) {
                $stmt->execute([$i+1,$s['title_ko']??'',$s['title_en']??'',$s['title_cn']??'',$s['description_ko']??'',$s['description_en']??'',$s['description_cn']??'',$s['image_url_ko']??'',$s['image_url_en']??'',$s['image_url_cn']??'']);
            }
            $pdo->commit();
            echo json_encode(['success'=>true,'message'=>'Problem Slides가 저장되었습니다.']);
        } catch(Exception $e) { $pdo->rollBack(); throw $e; }
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);


} catch (DomainException $e) {
    http_response_code(409);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
}
?>
