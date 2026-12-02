
<?php

try {
    // Подключение к базе данных
    $pdo = new PDO('sqlite:' . __DIR__ . '/sto.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Получение списка мастеров
    $mastersQuery = $pdo->query("
        SELECT id, name
        FROM employees
        WHERE position = 'Мастер'
        ORDER BY name
    ");

    $masters = $mastersQuery->fetchAll(PDO::FETCH_ASSOC);

    // Получение выбранного номера мастера
    $masterId = $_GET['master_id'] ?? '';

    // Проверка выбранного номера
    if (!is_string($masterId)) {
        $masterId = '';
    }

    if ($masterId !== '') {
        $validIds = array_column($masters, 'id');

        if (!ctype_digit($masterId) ||
            !in_array((int)$masterId, $validIds, false)) {
            $error = 'Выбранного мастера не существует.';
            $masterId = '';
        }
    }

    // Формирование запроса
    $sql = "
        SELECT
            e.id AS master_id,
            e.name AS master_name,
            w.work_date,
            s.name AS service_name,
            w.revenue
        FROM work_records w
        JOIN employees e ON w.employee_id = e.id
        JOIN services s ON w.service_id = s.id
    ";

    if ($masterId !== '') {
        $sql .= " WHERE e.id = :master_id";
    }

    $sql .= " ORDER BY e.name, w.work_date, w.work_time";

    // Выполнение запроса
    $statement = $pdo->prepare($sql);

    if ($masterId !== '') {
        $statement->bindValue(
            ':master_id',
            (int)$masterId,
            PDO::PARAM_INT
        );
    }

    $statement->execute();

    $records = $statement->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error = 'Ошибка подключения к базе данных.';
    $masters = [];
    $records = [];
}

// Функция защиты HTML
function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Оказанные услуги СТО</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background-color: #f4f4f4;
        }

        h1 {
            text-align: center;
        }

        .container {
            max-width: 1100px;
            margin: auto;
            padding: 25px;
            background: white;
            border-radius: 8px;
        }

        form {
            margin-bottom: 25px;
        }

        select, button {
            padding: 8px;
            font-size: 15px;
        }

        button {
            cursor: pointer;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 12px;
            text-align: left;
        }

        th {
            background-color: #333;
            color: white;
        }

        tr:nth-child(even) {
            background-color: #f2f2f2;
        }

        .error {
            color: red;
            margin-bottom: 15px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Список оказанных услуг СТО</h1>

    <?php if (isset($error)): ?>
        <p class="error"><?= escape($error) ?></p>
    <?php endif; ?>

    <form method="GET" action="index.php">

        <label for="master_id">Выберите мастера:</label>

        <select name="master_id" id="master_id">

            <option value="">Все мастера</option>

            <?php foreach ($masters as $master): ?>

                <option
                    value="<?= escape($master['id']) ?>"
                    <?= ((string)$master['id'] === $masterId)
                        ? 'selected'
                        : '' ?>
                >
                    <?= escape($master['id']) ?> -
                    <?= escape($master['name']) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit">Показать</button>

    </form>

    <?php if (count($records) > 0): ?>

        <table>

            <thead>
                <tr>
                    <th>Номер мастера</th>
                    <th>ФИО</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th>Стоимость</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($records as $record): ?>

                    <tr>
                        <td><?= escape($record['master_id']) ?></td>

                        <td><?= escape($record['master_name']) ?></td>

                        <td><?= escape($record['work_date']) ?></td>

                        <td><?= escape($record['service_name']) ?></td>

                        <td>
                            <?= number_format(
                                (float)$record['revenue'],
                                2,
                                ',',
                                ' '
                            ) ?> руб.
                        </td>
                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    <?php else: ?>

        <p>Оказанных услуг не найдено.</p>

    <?php endif; ?>

</div>

</body>
</html>
