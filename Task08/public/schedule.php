<?php
require __DIR__ . '/db.php';

$errors = [];
$success = '';

$mastersQuery = $pdo->query("
    SELECT id, name
    FROM employees
    WHERE position = 'Мастер' AND status = 'active'
    ORDER BY name
");
$masters = $mastersQuery->fetchAll();

$days = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employeeId = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);
    $day = filter_input(INPUT_POST, 'day_of_week', FILTER_VALIDATE_INT);
    $startTime = $_POST['start_time'] ?? '';
    $endTime = $_POST['end_time'] ?? '';

    $masterIds = array_map('intval', array_column($masters, 'id'));

    if (!$employeeId || !in_array($employeeId, $masterIds, true)) {
        $errors[] = 'Выберите действующего мастера.';
    }
    if (!$day || !isset($days[$day])) {
        $errors[] = 'Выберите день недели.';
    }

    $start = DateTime::createFromFormat('!H:i', $startTime);
    $end = DateTime::createFromFormat('!H:i', $endTime);
    if (!$start || !$end || $end <= $start) {
        $errors[] = 'Время окончания должно быть позже времени начала.';
    }

    if (!$errors) {
        $insert = $pdo->prepare("
            INSERT INTO schedules (employee_id, day_of_week, start_time, end_time)
            VALUES (:employee_id, :day_of_week, :start_time, :end_time)
        ");
        $insert->execute([
            'employee_id' => $employeeId,
            'day_of_week' => $day,
            'start_time' => $startTime,
            'end_time' => $endTime
        ]);
        $success = 'График работы успешно сохранён.';
    }
}

$scheduleQuery = $pdo->query("
    SELECT s.id, e.name, s.day_of_week, s.start_time, s.end_time
    FROM schedules s
    JOIN employees e ON e.id = s.employee_id
    ORDER BY e.name, s.day_of_week, s.start_time
");
$schedules = $scheduleQuery->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>График работы мастеров</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="container">
    <h1>График работы мастеров</h1>

    <?php if ($success !== ''): ?>
        <p class="success"><?= e($success) ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <label>
            Мастер
            <select name="employee_id" required>
                <option value="">Выберите мастера</option>
                <?php foreach ($masters as $master): ?>
                    <option value="<?= e($master['id']) ?>">
                        <?= e($master['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            День недели
            <select name="day_of_week" required>
                <option value="">Выберите день</option>
                <?php foreach ($days as $number => $dayName): ?>
                    <option value="<?= $number ?>"><?= e($dayName) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Начало работы
            <input type="time" name="start_time" required>
        </label>

        <label>
            Окончание работы
            <input type="time" name="end_time" required>
        </label>

        <button type="submit">Добавить график</button>
    </form>

    <h2>Существующий график</h2>
    <?php if ($schedules): ?>
        <table>
            <thead>
            <tr>
                <th>Мастер</th>
                <th>День недели</th>
                <th>Начало</th>
                <th>Окончание</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($schedules as $item): ?>
                <tr>
                    <td><?= e($item['name']) ?></td>
                    <td><?= e($days[(int)$item['day_of_week']] ?? '') ?></td>
                    <td><?= e($item['start_time']) ?></td>
                    <td><?= e($item['end_time']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>График пока не заполнен.</p>
    <?php endif; ?>

    <a class="back" href="index.php">← На главную</a>
</main>
</body>
</html>
