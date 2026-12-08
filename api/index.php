<?php
declare(strict_types=1);

/**
 * Точка входа REST API (/perfume-catalog/api/...).
 *
 * Уровни доступа маршрутов:
 *   public — без токена (/ping, /health, /login, /logout)
 *   any    — любой валидный JWT (/me)
 *   staff  — JWT с ролью admin или editor (CRUD каталога)
 *   admin  — только admin (пользователи, роли, блокировка, журнал действий — ПР11)
 *
 * CRUD-ресурсы описаны декларативно в api/resources.php,
 * общие обработчики (список / один / создание / изменение / удаление) — ниже.
 */

require __DIR__ . '/jwt.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Роли, которым открыта админ-панель
const STAFF_ROLES = ['admin', 'editor'];
// Допустимые значения users.role — ровно как enum в БД: ('user','editor','admin')
const USER_ROLES = ['admin', 'editor', 'user'];
// Загрузка фото товара (ПР10). Лимит 2 МБ совпадает с upload_max_filesize по умолчанию в php.ini
const UPLOAD_MAX_BYTES = 2 * 1024 * 1024;
const UPLOAD_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
// SVG — текст, поэтому libmagic определяет его по-разному; настоящий тип проверяет sanitizeSvg()
const SVG_MIMES = ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain'];
const MAX_IMAGES_PER_PRODUCT = 10;
const IMAGES_DIR = __DIR__ . '/../assets/img';
// image_path хранится в том же формате, что и у существующих товаров (так его ждёт публичный сайт)
const IMAGES_URL = '../perfume-catalog/assets/img/';
// Валидный bcrypt-хэш строки "password": проверяем его, если логин не найден,
// чтобы время ответа не выдавало, существует ли такой пользователь
const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

// CORS только для dev-сервера Vite (в проде админка и API на одном origin).
// Заголовки выставляются здесь; в api/.htaccess их быть не должно (иначе «*» перекроет список).
$allowedOrigins = ['http://localhost:5173', 'http://127.0.0.1:5173'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Max-Age: 86400');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ====================================================================
// Ответы, БД, JWT
// ====================================================================

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fail(string $message, int $status = 400, array $extra = []): never
{
    respond(['success' => false, 'error' => $message] + $extra, $status);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        require __DIR__ . '/../config/db.php'; // создаёт $pdo в области видимости функции
    }
    return $pdo;
}

function jwtConfig(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/jwt.php';
        if (strlen((string) $cfg['secret']) < 32) {
            fail('JWT secret is not configured', 500);
        }
    }
    return $cfg;
}

/** Тело запроса как массив (JSON). Пустое тело -> []. */
function jsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        fail('Invalid JSON body', 400);
    }
    return $data;
}

/** Достаёт токен из "Authorization: Bearer ...". */
function bearerToken(): ?string
{
    // После rewrite в .htaccess переменная приходит как REDIRECT_HTTP_AUTHORIZATION
    $header = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? null;

    if ($header === null && function_exists('getallheaders')) {
        $header = array_change_key_case(getallheaders())['authorization'] ?? null;
    }

    if (is_string($header) && preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
        return $m[1];
    }
    return null;
}

/** Middleware: проверяет JWT, возвращает payload или отвечает 401. */
function authenticate(): array
{
    $token = bearerToken();
    if ($token === null) {
        fail('Требуется авторизация', 401);
    }

    $cfg = jwtConfig();
    try {
        $payload = jwt_decode($token, $cfg['secret']);
    } catch (RuntimeException) {
        fail('Сессия истекла или токен недействителен', 401);
    }

    if (($payload['iss'] ?? '') !== $cfg['issuer']) {
        fail('Токен недействителен', 401);
    }

    // ПР11: роль и блокировку берём из БД, а не из токена. Иначе смена роли или блокировка
    // подействовала бы только после истечения токена (8 часов).
    try {
        $stmt = db()->prepare('SELECT `login`, `role`, `is_blocked` FROM `users` WHERE `id` = ?');
        $stmt->execute([(int) ($payload['sub'] ?? 0)]);
        $user = $stmt->fetch();
    } catch (PDOException $e) {
        handleDbError($e);
    }
    if (!$user) {
        fail('Пользователь не найден', 401);
    }
    if ((int) $user['is_blocked'] === 1) {
        fail('Учётная запись заблокирована', 401); // 401: фронтенд сбросит сессию и откроет вход
    }

    $payload['username'] = $user['login'];
    $payload['role'] = $user['role'] ?? 'user';
    return $payload;
}

/** Понятные ответы вместо «Server error» для типовых ошибок MySQL. */
function handleDbError(PDOException $e): never
{
    $code = (int) ($e->errorInfo[1] ?? 0);
    error_log('[api] DB error ' . $code . ': ' . $e->getMessage());

    if ($code === 1062) {
        fail('Запись с таким значением уже существует', 409);
    }
    if ($code === 1451) {
        fail('Нельзя удалить: есть связанные записи', 409);
    }
    if ($code === 1452) {
        fail('Указан несуществующий связанный объект', 422);
    }
    if (in_array($code, [1264, 1265, 1292, 1366, 1406], true)) {
        fail('Некорректное значение поля', 422);
    }
    fail('Server error', 500);
}

/**
 * Журнал действий администратора (ПР11): запись в таблицу admin_logs.
 * Логин администратора и подпись объекта хранятся копией — запись остаётся понятной,
 * даже если пользователя потом удалили. Сбой журнала не отменяет само действие.
 *
 * @param array $details что именно изменилось, например ['role' => 'user → editor']
 */
function auditLog(array $auth, string $action, string $targetType, ?int $targetId, string $targetLabel, array $details = []): void
{
    try {
        db()->prepare(
            'INSERT INTO `admin_logs` (`admin_id`, `admin_login`, `action`, `target_type`, `target_id`, `target_label`, `details`, `ip`) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (int) $auth['sub'],
            (string) ($auth['username'] ?? ''),
            $action,
            $targetType,
            $targetId,
            mb_substr($targetLabel, 0, 100),
            $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
        ]);
    } catch (Throwable $e) {
        error_log('[api] audit log: ' . $e->getMessage());
    }
}

/** Подпись записи для журнала: название, имя или логин. */
function auditLabel(array $item): string
{
    return (string) ($item['title'] ?? $item['name'] ?? $item['login'] ?? ('#' . ($item['id'] ?? '')));
}

/** Что изменилось в записи (по полям ресурса): ['price' => '1500.00 → 1700.00']. Длинные тексты — «изменено». */
function auditChanges(array $res, array $before, array $after): array
{
    $changes = [];
    foreach ($res['fields'] as $field => $spec) {
        if (!array_key_exists($field, $after)) {
            continue;
        }
        $old = (string) ($before[$field] ?? '');
        $new = (string) ($after[$field] ?? '');
        if ($old === $new) {
            continue;
        }
        $changes[$field] = ($spec['max'] ?? 255) > 255
            ? 'изменено'
            : mb_substr($old, 0, 80) . ' → ' . mb_substr($new, 0, 80);
    }
    return $changes;
}

/** Описание ресурсов из api/resources.php (читается один раз). */
function resources(): array
{
    static $all = null;
    return $all ??= require __DIR__ . '/resources.php';
}

function resource(string $name): array
{
    return resources()[$name];
}

// ====================================================================
// Маршрутизация
// ====================================================================

/** Сопоставляет шаблон '/products/:id' с путём; возвращает параметры или null. */
function matchPath(string $pattern, string $path): ?array
{
    $p = explode('/', trim($pattern, '/'));
    $u = explode('/', trim($path, '/'));
    if (count($p) !== count($u)) {
        return null;
    }

    $params = [];
    foreach ($p as $i => $segment) {
        if ($segment !== '' && $segment[0] === ':') {
            if ($u[$i] === '') {
                return null;
            }
            $params[substr($segment, 1)] = $u[$i];
        } elseif ($segment !== $u[$i]) {
            return null;
        }
    }
    return $params;
}

function idParam(array $params): int
{
    $raw = (string) ($params['id'] ?? '');
    if (!ctype_digit($raw) || (int) $raw <= 0) {
        fail('Invalid ID', 400);
    }
    return (int) $raw;
}

// ====================================================================
// Валидация входных данных
// ====================================================================

/** @return array{0: mixed, 1: ?string} [приведённое значение, текст ошибки] */
function castValue(array $spec, mixed $value): array
{
    switch ($spec['type']) {
        case 'string':
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                return [null, 'Ожидается строка'];
            }
            $text = (string) $value;
            if ($spec['trim'] ?? true) {
                $text = trim($text);
            }
            if (isset($spec['minLen']) && mb_strlen($text) < $spec['minLen']) {
                return [null, 'Минимальная длина — ' . $spec['minLen'] . ' симв.'];
            }
            $max = $spec['max'] ?? 255;
            if (mb_strlen($text) > $max) {
                return [null, 'Максимальная длина — ' . $max . ' симв.'];
            }
            if (isset($spec['maxBytes']) && strlen($text) > $spec['maxBytes']) {
                return [null, 'Слишком длинное значение (максимум ' . $spec['maxBytes'] . ' байт)'];
            }
            return [$text, null];

        case 'int':
            if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
                $value = (int) $value;
            }
            if (!is_int($value)) {
                return [null, 'Ожидается целое число'];
            }
            $min = $spec['min'] ?? 1;
            if ($value < $min) {
                return [null, 'Значение должно быть не меньше ' . $min];
            }
            if (isset($spec['max']) && $value > $spec['max']) {
                return [null, 'Значение должно быть не больше ' . $spec['max']];
            }
            return [$value, null];

        case 'bool':
            // PDO передаёт false как пустую строку, поэтому приводим к 0/1
            if (is_bool($value)) {
                return [(int) $value, null];
            }
            if ($value === 0 || $value === 1 || $value === '0' || $value === '1') {
                return [(int) $value, null];
            }
            return [null, 'Ожидается true/false'];

        case 'email':
            if (is_string($value) && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false) {
                return [trim($value), null];
            }
            return [null, 'Некорректный email'];

        case 'decimal':
            $numeric = is_int($value) || is_float($value)
                || (is_string($value) && preg_match('/^\d+(\.\d{1,2})?$/', trim($value)) === 1);
            if (!$numeric) {
                return [null, 'Ожидается число (не более 2 знаков после запятой)'];
            }
            $number = (float) $value;
            if ($number < ($spec['min'] ?? 0) || $number > ($spec['max'] ?? 99999999.99)) {
                return [null, 'Значение вне допустимого диапазона'];
            }
            return [number_format($number, 2, '.', ''), null];

        case 'enum':
            if (in_array($value, $spec['values'], true)) {
                return [$value, null];
            }
            return [null, 'Допустимые значения: ' . implode(', ', $spec['values'])];

        case 'date':
            if (is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
                && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return [$value, null];
            }
            return [null, 'Ожидается дата в формате ГГГГ-ММ-ДД'];
    }
    return [null, 'Неизвестный тип поля'];
}

/**
 * Проверяет тело запроса по описанию полей и возвращает только известные поля.
 * $partial = true (PUT): обязательность не требуется, нужны лишь переданные поля.
 * При ошибках отвечает 422 { error, errors: { поле: сообщение } }.
 */
function validateFields(array $fields, array $body, bool $partial): array
{
    $data = [];
    $errors = [];

    foreach ($fields as $name => $spec) {
        if (!array_key_exists($name, $body)) {
            if (!$partial && !empty($spec['required'])) {
                $errors[$name] = 'Обязательное поле';
            }
            continue;
        }

        $value = $body[$name];
        $isEmpty = $value === null || (is_string($value) && trim($value) === '');

        if ($isEmpty) {
            if ($partial && !empty($spec['keepIfEmpty'])) {
                continue; // например, пустой пароль при редактировании = «не менять»
            }
            if (!empty($spec['required'])) {
                $errors[$name] = 'Обязательное поле';
            } elseif (!empty($spec['nullable'])) {
                $data[$name] = null;
            }
            continue;
        }

        [$cast, $error] = castValue($spec, $value);
        if ($error !== null) {
            $errors[$name] = $error;
        } else {
            $data[$name] = $cast;
        }
    }

    if ($errors) {
        fail('Ошибка валидации', 422, ['errors' => $errors]);
    }
    return $data;
}

/** Проверка уникальности на уровне приложения (в БД UNIQUE есть не у всех таблиц). */
function checkUnique(array $res, array $data, ?int $exceptId): void
{
    foreach ($res['unique'] ?? [] as $field => $message) {
        if (!array_key_exists($field, $data) || $data[$field] === null) {
            continue;
        }
        $sql = 'SELECT `id` FROM `' . $res['table'] . '` WHERE `' . $field . '` = ?';
        $args = [$data[$field]];
        if ($exceptId !== null) {
            $sql .= ' AND `id` <> ?';
            $args[] = $exceptId;
        }
        $stmt = db()->prepare($sql . ' LIMIT 1');
        $stmt->execute($args);
        if ($stmt->fetchColumn() !== false) {
            fail($message, 409);
        }
    }
}

// ====================================================================
// Универсальные CRUD-обработчики
// ====================================================================

function resourceFrom(array $res): string
{
    return '`' . $res['table'] . '` AS `' . $res['alias'] . '`'
        . (isset($res['joins']) ? ' ' . $res['joins'] : '');
}

function resourceSelect(array $res): string
{
    return $res['select'] ?? ('`' . $res['alias'] . '`.*');
}

function fetchOne(array $res, int $id): ?array
{
    $sql = 'SELECT ' . resourceSelect($res) . ' FROM ' . resourceFrom($res)
        . ' WHERE `' . $res['alias'] . '`.`id` = ?';
    $stmt = db()->prepare($sql);
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * GET /<resource>?page=1&perPage=20&search=...&sort=...&order=asc|desc&<фильтры>
 * Ответ: { success, items, total, page, perPage, pages }
 */
function resourceList(array $res): array
{
    $alias = $res['alias'];
    $where = [];
    $params = [];

    foreach ($res['filters'] ?? [] as $param => [$column, $op]) {
        $value = $_GET[$param] ?? '';
        if (is_string($value) && $value !== '') {
            $where[] = "$column $op ?";
            $params[] = $value;
        }
    }

    $search = $_GET['search'] ?? '';
    if (is_string($search) && trim($search) !== '' && !empty($res['search'])) {
        $like = '%' . addcslashes(trim($search), '%_\\') . '%';
        $parts = [];
        foreach ($res['search'] as $column) {
            $parts[] = "$column LIKE ?";
            $params[] = $like;
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    // Сортировка только по белому списку колонок
    $sortKey = $_GET['sort'] ?? '';
    $sorts = $res['sort'] ?? [];
    $hasSort = is_string($sortKey) && isset($sorts[$sortKey]);
    $orderCol = $hasSort ? $sorts[$sortKey] : '`' . $alias . '`.`id`';
    $order = strtolower((string) ($_GET['order'] ?? ''));
    if ($order === 'asc') {
        $dir = 'ASC';
    } elseif ($order === 'desc') {
        $dir = 'DESC';
    } else {
        $dir = $hasSort ? 'ASC' : 'DESC';
    }

    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int) ($_GET['perPage'] ?? 20)));
    $offset = ($page - 1) * $perPage;

    $from = resourceFrom($res);
    $sql = 'SELECT ' . resourceSelect($res) . " FROM $from $whereSql"
        . " ORDER BY $orderCol $dir, `$alias`.`id` DESC LIMIT ? OFFSET ?";
    $stmt = db()->prepare($sql);
    foreach ($params as $i => $value) {
        $stmt->bindValue($i + 1, $value);
    }
    $stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $items = $stmt->fetchAll();

    $countStmt = db()->prepare("SELECT COUNT(*) FROM $from $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    return [
        'success' => true,
        'items'   => $items,
        'total'   => $total,
        'page'    => $page,
        'perPage' => $perPage,
        'pages'   => (int) ceil($total / $perPage),
    ];
}

function resourceGet(array $res, array $params): array
{
    $item = fetchOne($res, idParam($params));
    if ($item === null) {
        fail('Not found', 404);
    }
    return ['success' => true, 'item' => $item];
}

function resourceCreate(array $res, array $auth): never
{
    $data = validateFields($res['fields'], jsonBody(), false);
    if (!$data) {
        fail('Нет данных для сохранения', 422);
    }
    checkUnique($res, $data, null);
    if (isset($res['beforeSave'])) {
        $data = $res['beforeSave']($data, true);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $columns = array_keys($data);
        $sql = 'INSERT INTO `' . $res['table'] . '` (`' . implode('`, `', $columns) . '`) VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $pdo->prepare($sql)->execute(array_values($data));
        $id = (int) $pdo->lastInsertId();
        if (isset($res['afterInsert'])) {
            $res['afterInsert']($id);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $item = fetchOne($res, $id);
    if (isset($res['afterCreate'])) {
        $res['afterCreate']($item, $auth);
    } else {
        auditLog($auth, $res['entity'] . '.create', $res['entity'], $id, auditLabel($item));
    }
    respond(['success' => true, 'item' => $item], 201);
}

function resourceUpdate(array $res, array $params, array $auth): array
{
    $id = idParam($params);
    $before = fetchOne($res, $id);
    if ($before === null) {
        fail('Not found', 404);
    }

    $data = validateFields($res['fields'], jsonBody(), true);
    if (!$data) {
        fail('Нет данных для обновления', 422);
    }
    if (isset($res['canUpdate'])) {
        $error = $res['canUpdate']($id, $data, $auth);
        if ($error !== null) {
            fail($error, 403);
        }
    }
    checkUnique($res, $data, $id);
    if (isset($res['beforeSave'])) {
        $data = $res['beforeSave']($data, false);
    }

    $set = implode(', ', array_map(fn($column) => "`$column` = ?", array_keys($data)));
    $values = array_values($data);
    $values[] = $id;
    db()->prepare('UPDATE `' . $res['table'] . "` SET $set WHERE `id` = ?")->execute($values);

    $item = fetchOne($res, $id);
    if (isset($res['afterUpdate'])) {
        $res['afterUpdate']($id, $before, $item, $data, $auth);
    } else {
        $changes = auditChanges($res, $before, $item);
        if ($changes) {
            auditLog($auth, $res['entity'] . '.update', $res['entity'], $id, auditLabel($item), $changes);
        }
    }
    return ['success' => true, 'item' => $item];
}

function resourceDelete(array $res, array $params, array $auth): array
{
    $id = idParam($params);
    $item = fetchOne($res, $id);
    if ($item === null) {
        fail('Not found', 404);
    }
    if (isset($res['canDelete'])) {
        $error = $res['canDelete']($id, $auth);
        if ($error !== null) {
            fail($error, 403);
        }
    }

    // Проверка связей повторяет поведение БД: brands/perfume_types — ON DELETE RESTRICT
    // (без проверки MySQL вернул бы ошибку 1451), collections/families — ON DELETE SET NULL
    // (в ресурсе families связей не блокируем: БД сама обнулит family_id у товаров).
    foreach ($res['dependents'] ?? [] as [$table, $column, $label]) {
        $stmt = db()->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` = ?");
        $stmt->execute([$id]);
        $count = (int) $stmt->fetchColumn();
        if ($count > 0) {
            fail(
                "Нельзя удалить: связано $label — $count. Сначала удалите или переназначьте их.",
                409,
                ['dependents' => $count]
            );
        }
    }

    // Файлы, загруженные через админку, собираем до удаления: строки product_images уйдут каскадом
    $files = isset($res['filesOnDelete']) ? $res['filesOnDelete']($id) : [];

    db()->prepare('DELETE FROM `' . $res['table'] . '` WHERE `id` = ?')->execute([$id]);

    foreach ($files as $file) {
        @unlink($file);
    }
    if (isset($res['afterDelete'])) {
        $res['afterDelete']($id, $item, $auth);
    } else {
        auditLog($auth, $res['entity'] . '.delete', $res['entity'], $id, auditLabel($item));
    }
    return ['success' => true];
}

/** Маршруты CRUD для ресурса из api/resources.php (у readOnly-ресурса только GET). */
function crudRoutes(string $name, array $res): array
{
    $access = $res['access'] ?? 'staff';
    // Имя объекта для журнала действий: products -> product.create / product.update / product.delete
    $entities = ['products' => 'product', 'brands' => 'brand', 'categories' => 'category', 'families' => 'family', 'collections' => 'collection', 'users' => 'user'];
    $res['entity'] ??= $entities[$name] ?? $name;
    $routes = [
        ['GET', "/$name",     fn($auth, $p) => resourceList($res), $access],
        ['GET', "/$name/:id", fn($auth, $p) => resourceGet($res, $p), $access],
    ];
    if (!empty($res['readOnly'])) {
        return $routes;
    }
    return array_merge($routes, [
        ['POST',   "/$name",     fn($auth, $p) => resourceCreate($res, $auth), $access],
        ['PUT',    "/$name/:id", fn($auth, $p) => resourceUpdate($res, $p, $auth), $access],
        ['DELETE', "/$name/:id", fn($auth, $p) => resourceDelete($res, $p, $auth), $access],
    ]);
}

// ====================================================================
// Пользователи (ПР11): смена роли и блокировка
// ====================================================================

/** Пользователь для проверок перед изменением; 404, если не найден. */
function userRow(int $id): array
{
    $stmt = db()->prepare('SELECT `id`, `login`, `role`, `is_blocked` FROM `users` WHERE `id` = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row === false) {
        fail('Not found', 404);
    }
    return $row;
}

/** PUT /users/:id/role  { "role": "admin" | "editor" | "user" } */
function userRoleChange(array $params, array $auth): array
{
    $id = idParam($params);
    $user = userRow($id);
    $data = validateFields(
        ['role' => ['type' => 'enum', 'values' => USER_ROLES, 'required' => true]],
        jsonBody(),
        false
    );
    $role = $data['role'];

    if ($id === (int) $auth['sub'] && $role !== 'admin') {
        fail('Нельзя снять с себя роль администратора', 403);
    }
    if ($user['role'] !== $role) {
        db()->prepare('UPDATE `users` SET `role` = ? WHERE `id` = ?')->execute([$role, $id]);
        auditLog($auth, 'user.role_change', 'user', $id, (string) $user['login'], [
            'role' => ($user['role'] ?? 'user') . ' → ' . $role,
        ]);
    }
    return ['success' => true, 'item' => fetchOne(resource('users'), $id)];
}

/** PUT /users/:id/block  { "blocked": true | false } */
function userBlockChange(array $params, array $auth): array
{
    $id = idParam($params);
    $user = userRow($id);
    $data = validateFields(
        ['blocked' => ['type' => 'bool', 'required' => true]],
        jsonBody(),
        false
    );
    $blocked = (int) $data['blocked'];

    if ($blocked === 1 && $id === (int) $auth['sub']) {
        fail('Нельзя заблокировать собственную учётную запись', 403);
    }
    if ((int) $user['is_blocked'] !== $blocked) {
        db()->prepare('UPDATE `users` SET `is_blocked` = ? WHERE `id` = ?')->execute([$blocked, $id]);
        auditLog($auth, $blocked === 1 ? 'user.block' : 'user.unblock', 'user', $id, (string) $user['login']);
    }
    return ['success' => true, 'item' => fetchOne(resource('users'), $id)];
}

// ====================================================================
// Фото товара (ПР10): у товара может быть несколько фото, одно из них главное
// ====================================================================

/**
 * Очистка SVG от активного содержимого (XSS): скрипты, обработчики on*, внешние ссылки, foreignObject.
 * Возвращает безопасную разметку или null, если это не корректный SVG.
 */
function sanitizeSvg(string $raw): ?string
{
    if ($raw === '' || stripos($raw, '<svg') === false || preg_match('/<!(DOCTYPE|ENTITY)/i', $raw)) {
        return null; // DOCTYPE/ENTITY не допускаем: XXE и «billion laughs»
    }

    $previous = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $loaded = $doc->loadXML($raw, LIBXML_NONET | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $doc->documentElement;
    if (!$loaded || $root === null || strtolower($root->localName) !== 'svg'
        || $root->namespaceURI !== 'http://www.w3.org/2000/svg') {
        return null;
    }

    // Опасные CSS-конструкции: скрипты, @import и любые url(...) кроме #якорей и встроенных растров
    $badCss = '/javascript:|expression\s*\(|@import|url\(\s*+[\'"]?+\s*+(?!#|data:image\/(?:png|jpe?g|gif|webp))/i';
    $badTags = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'set', 'animate', 'handler', 'listener'];

    $elements = [];
    foreach ($doc->getElementsByTagName('*') as $element) {
        $elements[] = $element; // копия: список DOM «живой», а мы удаляем узлы
    }
    foreach ($elements as $element) {
        $tag = strtolower($element->localName);
        if (in_array($tag, $badTags, true) || ($tag === 'style' && preg_match($badCss, $element->textContent))) {
            $element->parentNode?->removeChild($element);
            continue;
        }
        foreach (iterator_to_array($element->attributes) as $attr) {
            $name = strtolower($attr->localName);
            $value = trim($attr->value);
            $remove = str_starts_with($name, 'on')
                || ($name === 'href' && !preg_match('/^(#|data:image\/(?:png|jpe?g|gif|webp);base64,)/i', $value))
                || ($name === 'style' && preg_match($badCss, $value))
                || preg_match('/^\s*javascript:/i', $value);
            if ($remove) {
                $element->removeAttributeNode($attr);
            }
        }
    }

    return $doc->saveXML($root) ?: null;
}

/** Файл, загруженный через админку (product-<id>-<hex>.<ext>). Демо-картинки сайта не трогаем. */
function uploadedImageFile(string $path): ?string
{
    $name = basename($path);
    if (preg_match('/^product-\d+-[a-f0-9]{16}\.(jpg|png|webp|svg)$/', $name) !== 1) {
        return null;
    }
    $file = IMAGES_DIR . '/' . $name;
    return is_file($file) ? $file : null;
}

/** Файлы товара, загруженные через админку (чтобы убрать их с диска вместе с товаром). */
function productUploadedFiles(int $productId): array
{
    $stmt = db()->prepare('SELECT `image_path` FROM `product_images` WHERE `product_id` = ?');
    $stmt->execute([$productId]);
    $files = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $path) {
        $file = uploadedImageFile((string) $path);
        if ($file !== null) {
            $files[] = $file;
        }
    }
    return $files;
}

function productMustExist(int $id): void
{
    $stmt = db()->prepare('SELECT 1 FROM `products` WHERE `id` = ?');
    $stmt->execute([$id]);
    if ($stmt->fetchColumn() === false) {
        fail('Not found', 404);
    }
}

/** Выполняет $work в транзакции; при ошибке откатывает и пробрасывает исключение дальше. */
function inTransaction(callable $work): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $work();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Фото товара: главное (is_main = 1) первым, остальные по порядку добавления. */
function productImages(int $productId): array
{
    $stmt = db()->prepare(
        'SELECT `id`, `image_path`, `is_main` FROM `product_images` WHERE `product_id` = ? '
        . 'ORDER BY (`is_main` = 1) DESC, `id` ASC'
    );
    $stmt->execute([$productId]);
    return array_map(
        static fn(array $r): array => [
            'id'         => (int) $r['id'],
            'image_path' => $r['image_path'],
            'is_main'    => (int) $r['is_main'] === 1 ? 1 : 0,
        ],
        $stmt->fetchAll()
    );
}

/** Запись фото должна принадлежать товару; иначе 404. */
function productImageRow(int $productId, int $imageId): array
{
    $stmt = db()->prepare('SELECT `id`, `image_path`, `is_main` FROM `product_images` WHERE `id` = ? AND `product_id` = ?');
    $stmt->execute([$imageId, $productId]);
    $row = $stmt->fetch();
    if ($row === false) {
        fail('Not found', 404);
    }
    return $row;
}

/** Делает фото главным, у остальных фото товара снимает флаг (заодно чистит нестандартные значения is_main). */
function setMainImage(int $productId, int $imageId): void
{
    db()->prepare('UPDATE `product_images` SET `is_main` = 0 WHERE `product_id` = ? AND `id` <> ?')
        ->execute([$productId, $imageId]);
    db()->prepare('UPDATE `product_images` SET `is_main` = 1 WHERE `id` = ?')->execute([$imageId]);
}

/** GET /products/:id/images */
function productImagesList(array $params): array
{
    $id = idParam($params);
    productMustExist($id);
    return ['success' => true, 'images' => productImages($id)];
}

/**
 * POST /products/:id/images — multipart/form-data, поле «image» (JPG/PNG/WebP до 2 МБ), один файл за запрос.
 * Необязательное поле is_main=1 делает фото главным. Если у товара ещё нет главного фото,
 * первое загруженное становится главным автоматически.
 */
function productImageUpload(array $params): array
{
    $id = idParam($params);
    productMustExist($id);

    $count = db()->prepare('SELECT COUNT(*) FROM `product_images` WHERE `product_id` = ?');
    $count->execute([$id]);
    if ((int) $count->fetchColumn() >= MAX_IMAGES_PER_PRODUCT) {
        fail('У товара может быть не более ' . MAX_IMAGES_PER_PRODUCT . ' фото', 422);
    }

    // Если тело больше post_max_size, PHP молча обнуляет $_FILES
    if (!$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        fail('Файл слишком большой (максимум 2 МБ)', 413);
    }
    $file = $_FILES['image'] ?? null;
    if (!is_array($file) || is_array($file['error'])) {
        fail('Файл не передан (поле image)', 422);
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        fail('Файл слишком большой (максимум 2 МБ)', 413);
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        fail('Не удалось загрузить файл', 422);
    }
    if ($file['size'] > UPLOAD_MAX_BYTES) {
        fail('Файл слишком большой (максимум 2 МБ)', 413);
    }

    // Тип определяем по содержимому, а не по имени/заявленному MIME клиента
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $svg = null; // очищенное содержимое, если загружен SVG
    if (isset(UPLOAD_TYPES[$mime])) {
        if (@getimagesize($file['tmp_name']) === false) {
            fail('Допустимы изображения JPG, PNG, WebP или SVG', 422);
        }
        $ext = UPLOAD_TYPES[$mime];
    } elseif (in_array($mime, SVG_MIMES, true)) {
        $svg = sanitizeSvg((string) file_get_contents($file['tmp_name']));
        if ($svg === null) {
            fail('Некорректный SVG-файл', 422);
        }
        $ext = 'svg';
    } else {
        fail('Допустимы изображения JPG, PNG, WebP или SVG', 422);
    }

    if (!is_dir(IMAGES_DIR) && !mkdir(IMAGES_DIR, 0775, true) && !is_dir(IMAGES_DIR)) {
        fail('Папка для изображений недоступна', 500);
    }
    // Имя генерируем сами: исходное имя файла пользователя на диск не попадает
    $name = sprintf('product-%d-%s.%s', $id, bin2hex(random_bytes(8)), $ext);
    // SVG сохраняем только очищенным (без скриптов), а не исходный файл пользователя
    $saved = $svg !== null
        ? file_put_contents(IMAGES_DIR . '/' . $name, $svg) !== false
        : move_uploaded_file($file['tmp_name'], IMAGES_DIR . '/' . $name);
    if (!$saved) {
        fail('Не удалось сохранить файл', 500);
    }

    try {
        $imageId = inTransaction(function () use ($id, $name): int {
            $hasMain = db()->prepare('SELECT 1 FROM `product_images` WHERE `product_id` = ? AND `is_main` = 1 LIMIT 1');
            $hasMain->execute([$id]);
            $makeMain = $hasMain->fetchColumn() === false || ($_POST['is_main'] ?? '') === '1';

            db()->prepare('INSERT INTO `product_images` (`product_id`, `image_path`, `is_main`) VALUES (?, ?, 0)')
                ->execute([$id, IMAGES_URL . $name]);
            $newId = (int) db()->lastInsertId();
            if ($makeMain) {
                setMainImage($id, $newId);
            }
            return $newId;
        });
    } catch (Throwable $e) {
        @unlink(IMAGES_DIR . '/' . $name);
        throw $e;
    }

    $row = productImageRow($id, $imageId);
    return [
        'success' => true,
        'image'   => ['id' => $imageId, 'image_path' => $row['image_path'], 'is_main' => (int) $row['is_main'] === 1 ? 1 : 0],
    ];
}

/** PUT /products/:id/images/:imageId/main */
function productImageMain(array $params): array
{
    $id = idParam($params);
    $imageId = idParam(['id' => $params['imageId'] ?? '']);
    productMustExist($id);
    productImageRow($id, $imageId);

    inTransaction(function () use ($id, $imageId): void {
        setMainImage($id, $imageId);
    });
    return ['success' => true, 'images' => productImages($id)];
}

/** DELETE /products/:id/images/:imageId — если удалили главное, главным становится самое раннее из оставшихся. */
function productImageDelete(array $params): array
{
    $id = idParam($params);
    $imageId = idParam(['id' => $params['imageId'] ?? '']);
    productMustExist($id);
    $row = productImageRow($id, $imageId);

    inTransaction(function () use ($id, $imageId, $row): void {
        db()->prepare('DELETE FROM `product_images` WHERE `id` = ?')->execute([$imageId]);
        if ((int) $row['is_main'] === 1) {
            $next = db()->prepare('SELECT `id` FROM `product_images` WHERE `product_id` = ? ORDER BY `id` ASC LIMIT 1');
            $next->execute([$id]);
            $nextId = $next->fetchColumn();
            if ($nextId !== false) {
                setMainImage($id, (int) $nextId);
            }
        }
    });

    $file = uploadedImageFile((string) $row['image_path']); // демо-картинки сайта с диска не удаляем
    if ($file !== null) {
        @unlink($file);
    }
    return ['success' => true, 'images' => productImages($id)];
}

// ====================================================================
// Таблица маршрутов: [метод, шаблон пути, обработчик, уровень доступа]
// ====================================================================

$routes = [
    ['GET', '/ping', fn() => ['success' => true, 'message' => 'pong', 'time' => date('c')], 'public'],

    ['GET', '/health', function () {
        try {
            db()->query('SELECT 1');
            return ['success' => true, 'db' => 'ok'];
        } catch (Throwable $e) {
            error_log('[api] health: ' . $e->getMessage());
            fail('DB error', 500, ['db' => 'error']);
        }
    }, 'public'],

    // Контракт для фронтенда: { login, password } -> { success, token, user: { id, username, role } }
    ['POST', '/login', function () {
        $body = jsonBody();
        $login = trim((string) ($body['login'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($login === '' || $password === '') {
            fail('Введите логин и пароль', 422);
        }

        $stmt = db()->prepare('SELECT id, login AS username, password_hash, role, is_blocked FROM users WHERE login = ?');
        $stmt->execute([$login]);
        $user = $stmt->fetch();

        $passwordOk = password_verify($password, $user['password_hash'] ?? DUMMY_HASH);
        if (!$user || !$passwordOk) {
            fail('Неверный логин или пароль', 401);
        }
        // Пароль верный, но учётная запись заблокирована (ПР11). Проверяем после пароля,
        // чтобы по ответу нельзя было узнать статус чужой учётной записи.
        if ((int) $user['is_blocked'] === 1) {
            fail('Учётная запись заблокирована. Обратитесь к администратору', 403);
        }

        $role = $user['role'] ?? 'user'; // в БД role допускает NULL
        $cfg = jwtConfig();
        $now = time();
        $token = jwt_encode([
            'iss'      => $cfg['issuer'],
            'sub'      => (int) $user['id'],
            'username' => $user['username'],
            'role'     => $role,
            'iat'      => $now,
            'exp'      => $now + (int) $cfg['ttl'],
        ], $cfg['secret']);

        return [
            'success' => true,
            'token'   => $token,
            'user'    => ['id' => (int) $user['id'], 'username' => $user['username'], 'role' => $role],
        ];
    }, 'public'],

    // Фото товара (ПР10): список, загрузка (multipart), смена главного, удаление
    ['GET',    '/products/:id/images',                fn($auth, $p) => productImagesList($p),  'staff'],
    ['POST',   '/products/:id/images',                fn($auth, $p) => productImageUpload($p), 'staff'],
    ['PUT',    '/products/:id/images/:imageId/main',  fn($auth, $p) => productImageMain($p),   'staff'],
    ['DELETE', '/products/:id/images/:imageId',       fn($auth, $p) => productImageDelete($p), 'staff'],

    // Пользователи (ПР11, только admin): смена роли и блокировка. Список/удаление — CRUD из resources.php
    ['PUT', '/users/:id/role',  fn($auth, $p) => userRoleChange($p, $auth),  'admin'],
    ['PUT', '/users/:id/block', fn($auth, $p) => userBlockChange($p, $auth), 'admin'],

    // JWT хранится на клиенте, поэтому «выход» = удаление токена в браузере
    ['POST', '/logout', fn() => ['success' => true], 'public'],

    // Текущий пользователь (актуальные данные из БД): фронтенд зовёт после перезагрузки страницы
    ['GET', '/me', function (array $auth) {
        $stmt = db()->prepare('SELECT id, login AS username, role FROM users WHERE id = ?');
        $stmt->execute([(int) $auth['sub']]);
        $user = $stmt->fetch();
        if (!$user) {
            fail('Пользователь не найден', 401);
        }
        $user['role'] = $user['role'] ?? 'user';
        return ['success' => true, 'user' => $user];
    }, 'any'],
];

foreach (resources() as $resourceName => $resource) {
    array_push($routes, ...crudRoutes($resourceName, $resource));
}

// ====================================================================
// Разбор запроса и выполнение
// ====================================================================

// "/perfume-catalog/api/ping?x=1" -> "/ping"
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*?/api(?=/|$)#', '', $path, 1);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$handler = null;
$access = 'staff';
$routeParams = [];
$pathKnown = false;

foreach ($routes as [$routeMethod, $pattern, $routeHandler, $routeAccess]) {
    $found = matchPath($pattern, $path);
    if ($found === null) {
        continue;
    }
    $pathKnown = true;
    if ($routeMethod !== $method) {
        continue;
    }
    $handler = $routeHandler;
    $access = $routeAccess;
    $routeParams = $found;
    break;
}

if ($handler === null) {
    fail($pathKnown ? 'Method not allowed' : 'Not found', $pathKnown ? 405 : 404);
}

$auth = null;
if ($access !== 'public') {
    $auth = authenticate();
    $allowedRoles = match ($access) {
        'any'   => null,          // достаточно валидного токена
        'admin' => ['admin'],
        default => STAFF_ROLES,   // 'staff'
    };
    if ($allowedRoles !== null && !in_array($auth['role'] ?? '', $allowedRoles, true)) {
        fail('Доступ запрещён', 403);
    }
}

try {
    respond($handler($auth, $routeParams));
} catch (PDOException $e) {
    handleDbError($e);
} catch (Throwable $e) {
    error_log('[api] ' . $e->getMessage());
    fail('Server error', 500);
}
