<?php
$eventsFile = __DIR__ . '/events.csv';
$categoriesFile = __DIR__ . '/categories.csv';
$holidaysFile = __DIR__ . '/korea_holidays_2020_2030.csv';
$eventHeaders = ['id', 'date', 'title', 'category_id', 'location', 'description'];
$categoryHeaders = ['id', 'name', 'color', 'visible'];

function ensureCsvFile(string $path, array $headers): void
{
    if (!file_exists($path)) {
        $fp = fopen($path, 'w');
        if ($fp) {
            fputcsv($fp, $headers);
            fclose($fp);
        }
    }
}

function readCsvRows(string $path): array
{
    $rows = [];
    if (!file_exists($path)) {
        return $rows;
    }

    $fp = fopen($path, 'r');
    if (!$fp) {
        return $rows;
    }

    if (!flock($fp, LOCK_SH)) {
        fclose($fp);
        return $rows;
    }

    $headers = fgetcsv($fp);
    if ($headers === false) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return $rows;
    }

    $headers = array_map(function ($header) {
        $header = trim((string) $header);
        return str_replace("\xEF\xBB\xBF", '', $header);
    }, $headers);

    while (($row = fgetcsv($fp)) !== false) {
        if (count($row) === 0 || trim(implode('', $row)) === '') {
            continue;
        }

        $row = array_map(function ($value) {
            return trim((string) $value);
        }, $row);

        $combined = array_combine($headers, array_pad($row, count($headers), ''));
        if ($combined !== false) {
            $rows[] = $combined;
        }
    }

    flock($fp, LOCK_UN);
    fclose($fp);
    return $rows;
}

function writeCsvRows(string $path, array $headers, array $rows): bool
{
    $fp = fopen($path, 'w');
    if (!$fp) {
        return false;
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }

    fputcsv($fp, $headers);
    foreach ($rows as $row) {
        $values = [];
        foreach ($headers as $header) {
            $values[] = $row[$header] ?? '';
        }
        fputcsv($fp, $values);
    }

    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

function getNextId(array $rows): int
{
    $max = 0;
    foreach ($rows as $row) {
        $id = isset($row['id']) ? (int)$row['id'] : 0;
        if ($id > $max) {
            $max = $id;
        }
    }
    return $max + 1;
}

function findRowById(array $rows, string $id): ?array
{
    foreach ($rows as $row) {
        if ((string)$row['id'] === (string)$id) {
            return $row;
        }
    }
    return null;
}

function filterRowsById(array $rows, string $id): array
{
    return array_filter($rows, fn($row) => (string)$row['id'] !== (string)$id);
}

ensureCsvFile($eventsFile, $eventHeaders);
ensureCsvFile($categoriesFile, $categoryHeaders);
$events = readCsvRows($eventsFile);
$categories = readCsvRows($categoriesFile);
$holidayFiles = [
    $holidaysFile,
    __DIR__ . '/holidays.csv',
];

$holidayMap = [];
foreach ($holidayFiles as $holidayFile) {
    if (!file_exists($holidayFile)) {
        continue;
    }

    $holidayRows = readCsvRows($holidayFile);
    foreach ($holidayRows as $h) {
        $dateValue = trim((string)($h['date'] ?? ''));
        if ($dateValue === '') {
            continue;
        }

        $nameValue = trim((string)($h['name'] ?? ''));
        if ($nameValue === '') {
            $nameValue = trim((string)($h['holiday_name'] ?? ''));
        }
        if ($nameValue === '') {
            $nameValue = trim((string)($h['holiday'] ?? ''));
        }
        if ($nameValue !== '') {
            $holidayMap[$dateValue] = $nameValue;
        }
    }
}

$messages = [];
$error = null;

$categoryMap = [];
foreach ($categories as $category) {
    $categoryMap[$category['id']] = $category;
}
$hasStoredCategories = count($categories) > 0;

function writeCategories(array $categories): bool
{
    global $categoriesFile, $categoryHeaders;
    return writeCsvRows($categoriesFile, $categoryHeaders, $categories);
}

function writeEvents(array $events): bool
{
    global $eventsFile, $eventHeaders;
    return writeCsvRows($eventsFile, $eventHeaders, $events);
}

function sanitizeText(string $text): string
{
    return trim(str_replace(["\r", "\n"], [' ', ' '], $text));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    switch ($action) {
        case 'add_category':
            $name = sanitizeText($_POST['category_name'] ?? '');
            $color = sanitizeText($_POST['category_color'] ?? '#4a90e2');
            if ($name === '') {
                $error = '카테고리 이름을 입력해야 합니다.';
            } else {
                $newCategory = [
                    'id' => (string)getNextId($categories),
                    'name' => $name,
                    'color' => $color ?: '#4a90e2',
                    'visible' => '1',
                ];
                $categories[] = $newCategory;
                writeCategories($categories);
                $messages[] = '카테고리가 추가되었습니다.';
            }
            break;

        case 'update_category':
            $categoryId = $_POST['category_id'] ?? '';
            $name = sanitizeText($_POST['category_name'] ?? '');
            $color = sanitizeText($_POST['category_color'] ?? '#4a90e2');
            foreach ($categories as &$category) {
                if ((string)$category['id'] === (string)$categoryId) {
                    if ($name !== '') {
                        $category['name'] = $name;
                    }
                    $category['color'] = $color ?: '#4a90e2';
                    break;
                }
            }
            unset($category);
            writeCategories($categories);
            $messages[] = '카테고리 정보가 저장되었습니다.';
            break;

        case 'toggle_category':
            $categoryId = $_POST['category_id'] ?? '';
            foreach ($categories as &$category) {
                if ((string)$category['id'] === (string)$categoryId) {
                    $category['visible'] = $category['visible'] === '1' ? '0' : '1';
                    break;
                }
            }
            unset($category);
            writeCategories($categories);
            break;

        case 'delete_category':
            $categoryId = $_POST['category_id'] ?? '';
            $assigned = array_filter($events, fn($event) => (string)$event['category_id'] === (string)$categoryId);
            if (count($assigned) > 0) {
                $error = '이 카테고리는 일정에 사용 중이므로 삭제할 수 없습니다.';
            } else {
                $categories = filterRowsById($categories, $categoryId);
                writeCategories($categories);
                $messages[] = '카테고리가 삭제되었습니다.';
            }
            break;

        case 'add_event':
            $date = sanitizeText($_POST['event_date'] ?? '');
            $title = sanitizeText($_POST['event_title'] ?? '');
            $categoryId = sanitizeText($_POST['event_category_id'] ?? '0');
            $location = sanitizeText($_POST['event_location'] ?? '');
            $description = sanitizeText($_POST['event_description'] ?? '');
            if ($title === '' || $date === '') {
                $error = '날짜와 제목은 필수 입력 항목입니다.';
            } else {
                $events[] = [
                    'id' => (string)getNextId($events),
                    'date' => $date,
                    'title' => $title,
                    'category_id' => $categoryId,
                    'location' => $location,
                    'description' => $description,
                ];
                writeEvents($events);
                $messages[] = '일정이 추가되었습니다.';
            }
            break;

        case 'edit_event':
            $eventId = $_POST['event_id'] ?? '';
            $date = sanitizeText($_POST['event_date'] ?? '');
            $title = sanitizeText($_POST['event_title'] ?? '');
            $categoryId = sanitizeText($_POST['event_category_id'] ?? '0');
            $location = sanitizeText($_POST['event_location'] ?? '');
            $description = sanitizeText($_POST['event_description'] ?? '');
            if ($title === '' || $date === '') {
                $error = '날짜와 제목은 필수 입력 항목입니다.';
            } else {
                foreach ($events as &$event) {
                    if ((string)$event['id'] === (string)$eventId) {
                        $event['date'] = $date;
                        $event['title'] = $title;
                        $event['category_id'] = $categoryId;
                        $event['location'] = $location;
                        $event['description'] = $description;
                        break;
                    }
                }
                unset($event);
                writeEvents($events);
                $messages[] = '일정이 수정되었습니다.';
            }
            break;

        case 'delete_event':
            $eventId = $_POST['event_id'] ?? '';
            $events = filterRowsById($events, $eventId);
            writeEvents($events);
            $messages[] = '일정이 삭제되었습니다.';
            break;
    }
    if (!$error) {
        $redirect = $_SERVER['PHP_SELF'];
        $query = [];
        if (isset($_GET['year'])) {
            $query['year'] = (int)$_GET['year'];
        }
        if (isset($_GET['month'])) {
            $query['month'] = (int)$_GET['month'];
        }
        if (count($query) > 0) {
            $redirect .= '?' . http_build_query($query);
        }
        header('Location: ' . $redirect);
        exit;
    }
}

$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
if ($month < 1) {
    $month = 1;
}
if ($month > 12) {
    $month = 12;
}

$firstDay = mktime(0, 0, 0, $month, 1, $year);
$startWeekday = (int)date('w', $firstDay);
$daysInMonth = (int)date('t', $firstDay);
$prevMonth = mktime(0, 0, 0, $month - 1, 1, $year);
$nextMonth = mktime(0, 0, 0, $month + 1, 1, $year);

// build events grouped by date
$eventsByDate = [];
foreach ($events as $event) {
    $category = $categoryMap[$event['category_id']] ?? null;
    $visible = $category['visible'] ?? '1';
    if ($category === null && !$hasStoredCategories) {
        $visible = '1';
    }
    if ($visible !== '1') {
        continue;
    }
    $eventsByDate[$event['date']][] = array_merge($event, ['category' => $category]);
}

function escapeHtml(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

$currentMonthLabel = date('Y년 n월', $firstDay);
$dayNames = ['일', '월', '화', '수', '목', '금', '토'];
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>공유 캘린더</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-header-top">
                <h1>카테고리 관리</h1>
            </div>
            <p>카테고리를 추가하고 색상과 표시 여부를 설정하세요.</p>
        </div>
        <section class="category-add">
            <button type="button" class="button" id="open-category-modal">카테고리 추가</button>
        </section>

        <section class="category-list">
            <?php if ($hasStoredCategories): ?>
                <?php foreach ($categories as $category): ?>
                    <div class="category-card" style="border-left-color: <?= escapeHtml($category['color']) ?>;">
                        <form method="post" class="category-form">
                            <input type="hidden" name="category_id" value="<?= escapeHtml($category['id']) ?>">
                            <label>이름
                                <input type="text" name="category_name" value="<?= escapeHtml($category['name']) ?>" autocomplete="off">
                            </label>
                            <label>색상
                                <input type="color" name="category_color" value="<?= escapeHtml($category['color']) ?>">
                            </label>
                            <div class="category-actions">
                                <button type="submit" name="action" value="update_category" class="small-button">저장</button>
                                <button type="submit" name="action" value="delete_category" class="small-button button-danger" onclick="return confirm('이 카테고리를 삭제하시겠습니까?');">삭제</button>
                            </div>
                        </form>
                        <form method="post" class="category-toggle">
                            <input type="hidden" name="action" value="toggle_category">
                            <input type="hidden" name="category_id" value="<?= escapeHtml($category['id']) ?>">
                            <label class="toggle-label">
                                <input type="checkbox" name="category_visible" <?= $category['visible'] === '1' ? 'checked' : '' ?> onchange="this.form.submit()">
                                표시
                            </label>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-categories">
                    <p>아직 추가된 카테고리가 없습니다.</p>
                    <p>새 카테고리를 추가하면 이곳에 표시됩니다.</p>
                </div>
            <?php endif; ?>
        </section>
    </aside>

    <main class="calendar-area">
        <header class="calendar-header">
            <button type="button" class="sidebar-toggle" aria-expanded="false" aria-controls="sidebar">☰</button>
            <div class="calendar-title"><?= escapeHtml($currentMonthLabel) ?></div>
            <div class="calendar-nav">
                <a class="nav-button" href="?year=<?= date('Y', $prevMonth) ?>&month=<?= date('n', $prevMonth) ?>">‹ 이전</a>
                <a class="nav-button" href="?year=<?= date('Y', $nextMonth) ?>&month=<?= date('n', $nextMonth) ?>">다음 ›</a>
            </div>
        </header>

        <?php if ($error): ?>
            <div class="message message-error"><?= escapeHtml($error) ?></div>
        <?php endif; ?>
        <?php foreach ($messages as $message): ?>
            <div class="message message-success"><?= escapeHtml($message) ?></div>
        <?php endforeach; ?>

        <div class="calendar-grid">
                <?php for ($i = 0; $i < count($dayNames); $i++):
                    $dayName = $dayNames[$i];
                    $headerClass = '';
                    if ($i === 0) { // 일요일
                        $headerClass = ' sun';
                    } elseif ($i === 6) { // 토요일
                        $headerClass = ' sat';
                    }
                ?>
                    <div class="calendar-cell calendar-cell-header<?= $headerClass ?>"><?= escapeHtml($dayName) ?></div>
                <?php endfor; ?>
            <?php for ($blank = 0; $blank < $startWeekday; $blank++): ?>
                <div class="calendar-cell calendar-cell-empty"></div>
            <?php endfor; ?>

            <?php for ($day = 1; $day <= $daysInMonth; $day++):
                $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $dayEvents = $eventsByDate[$date] ?? [];
                $weekday = (int)date('w', strtotime($date));
                $dateClass = '';
                if ($weekday === 0) { // sunday
                    $dateClass = ' sun';
                } elseif ($weekday === 6) { // saturday
                    $dateClass = ' sat';
                }
                if (isset($holidayMap[$date])) {
                    $dateClass .= ' holiday';
                }
                $holidayName = $holidayMap[$date] ?? '';
                $isToday = $date === date('Y-m-d');
                if ($isToday) {
                    $dateClass .= ' today';
                }
                ?>
                <div class="calendar-cell date-cell<?= $dateClass ?>" data-date="<?= escapeHtml($date) ?>">
                    <div class="date-header">
                        <div class="date-label"><?= $day ?></div>
                        <?php if ($holidayName !== ''): ?>
                            <div class="holiday-name"><?= escapeHtml($holidayName) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="event-list">
                        <?php foreach ($dayEvents as $event): ?>
                            <?php $cat = $categoryMap[$event['category_id']] ?? ['name' => '삭제됨', 'color' => '#999']; ?>
                            <button type="button" class="event-item" data-event-id="<?= escapeHtml($event['id']) ?>" data-event-date="<?= escapeHtml($event['date']) ?>" data-event-title="<?= escapeHtml($event['title']) ?>" data-event-category-id="<?= escapeHtml($event['category_id']) ?>" data-event-location="<?= escapeHtml($event['location']) ?>" data-event-description="<?= escapeHtml($event['description']) ?>" style="border-left-color: <?= escapeHtml($cat['color']) ?>;">
                                <?= escapeHtml($event['title']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endfor; ?>

            <?php
            $totalCells = $startWeekday + $daysInMonth;
            $remaining = ($totalCells % 7) === 0 ? 0 : 7 - ($totalCells % 7);
            for ($empty = 0; $empty < $remaining; $empty++):
            ?>
                <div class="calendar-cell calendar-cell-empty"></div>
            <?php endfor; ?>
        </div>
    </main>
</div>

<div class="modal" id="category-modal" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-header">
            <h2>카테고리 추가</h2>
            <button type="button" class="modal-close-button" data-close>&times;</button>
        </div>
        <form method="post">
            <input type="hidden" name="action" value="add_category">
            <div class="modal-body">
                <label>이름
                    <input type="text" name="category_name" placeholder="예: 업무" autocomplete="off" required>
                </label>
                <label>색상
                    <input type="color" name="category_color" value="#4a90e2">
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="button button-secondary" data-close>취소</button>
                <button type="submit" class="button">추가</button>
            </div>
        </form>
    </div>
</div>

<div class="modal" id="event-modal" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-header">
            <h2 id="event-modal-title">일정 추가</h2>
            <button type="button" class="modal-close-button" data-close>&times;</button>
        </div>
        <form id="event-form" method="post">
            <input type="hidden" name="action" value="add_event" id="event-action">
            <input type="hidden" name="event_id" value="" id="event-id">
            <div class="modal-body">
                <label>날짜
                    <input type="date" name="event_date" id="event-date" required readonly>
                </label>
                <label>제목 (필수)
                    <input type="text" name="event_title" id="event-title" required>
                </label>
                <label>카테고리
                    <select name="event_category_id" id="event-category-id">
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= escapeHtml($category['id']) ?>"><?= escapeHtml($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>장소
                    <input type="text" name="event_location" id="event-location" placeholder="예: 회의실 1">
                </label>
                <label>내용
                    <textarea name="event_description" id="event-description" rows="4" placeholder="상세 내용을 입력하세요."></textarea>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="button button-secondary" data-close>취소</button>
                <button type="submit" class="button">저장</button>
                <button type="button" class="button button-danger" id="event-delete-button">삭제</button>
            </div>
        </form>
    </div>
</div>

<div class="modal" id="confirm-modal" aria-hidden="true">
    <div class="modal-dialog modal-small">
        <div class="modal-header">
            <h2>일정 삭제 확인</h2>
            <button type="button" class="modal-close-button" data-close>&times;</button>
        </div>
        <div class="modal-body">
            <p>정말 이 일정을 삭제하시겠습니까?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="button button-secondary" data-close>취소</button>
            <button type="button" class="button button-danger" id="confirm-delete-button">삭제</button>
        </div>
    </div>
</div>

<script src="script.js"></script>
</body>
</html>
