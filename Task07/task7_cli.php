
<?php

try {
    // Подключение к базе данных
    $pdo = new PDO('sqlite:' . __DIR__ . '/sto.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Получение списка мастеров из базы данных
    $mastersQuery = $pdo->query("
        SELECT id, name
        FROM employees
        WHERE position = 'Мастер'
        ORDER BY name
    ");

    $masters = $mastersQuery->fetchAll(PDO::FETCH_ASSOC);

    // Вывод списка мастеров
    echo "СПИСОК МАСТЕРОВ СТО\n";
    echo "------------------------------\n";

    $masterIds = [];

    foreach ($masters as $master) {
        echo $master['id'] . " - " . $master['name'] . "\n";
        $masterIds[] = $master['id'];
    }

    // Ввод номера мастера
    echo "\nВведите номер мастера или нажмите Enter для вывода всех работ: ";
    $input = trim(fgets(STDIN));

    // Проверка введённого номера
    if ($input !== '') {
        if (!ctype_digit($input) || !in_array((int)$input, $masterIds, true)) {
            echo "Ошибка: такого номера мастера нет в базе данных.\n";
            exit;
        }

        $masterId = (int)$input;
    } else {
        $masterId = null;
    }

    // Формирование SQL-запроса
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

    if ($masterId !== null) {
        $sql .= " WHERE e.id = :master_id";
    }

    $sql .= " ORDER BY e.name, w.work_date, w.work_time";

    // Выполнение подготовленного запроса
    $statement = $pdo->prepare($sql);

    if ($masterId !== null) {
        $statement->bindValue(':master_id', $masterId, PDO::PARAM_INT);
    }

    $statement->execute();

    $records = $statement->fetchAll(PDO::FETCH_ASSOC);

    // Функции для правильного отображения кириллицы в таблице
    function displayWidth($value) {
        return function_exists('mb_strwidth')
            ? mb_strwidth($value, 'UTF-8')
            : strlen($value);
    }

    function padText($value, $width) {
        $spaces = $width - displayWidth($value);
        return $value . str_repeat(' ', max(0, $spaces));
    }

    // Заголовки таблицы
    $headers = [
        'Номер мастера',
        'ФИО',
        'Дата работы',
        'Услуга',
        'Стоимость'
    ];

    $rows = [];

    foreach ($records as $record) {
        $rows[] = [
            $record['master_id'],
            $record['master_name'],
            $record['work_date'],
            $record['service_name'],
            number_format($record['revenue'], 2, ',', ' ') . ' руб.'
        ];
    }

    // Вычисление ширины столбцов
    $widths = [];

    foreach ($headers as $index => $header) {
        $widths[$index] = displayWidth($header);

        foreach ($rows as $row) {
            $widths[$index] = max(
                $widths[$index],
                displayWidth((string)$row[$index])
            );
        }
    }

    // Вывод горизонтальной линии
    $line = '+';

    foreach ($widths as $width) {
        $line .= str_repeat('-', $width + 2) . '+';
    }

    echo "\nОКАЗАННЫЕ УСЛУГИ\n";
    echo $line . "\n";

    // Вывод заголовков
    echo '|';

    foreach ($headers as $index => $header) {
        echo ' ' . padText($header, $widths[$index]) . ' |';
    }

    echo "\n" . $line . "\n";

    // Вывод данных
    foreach ($rows as $row) {
        echo '|';

        foreach ($row as $index => $value) {
            echo ' ' . padText((string)$value, $widths[$index]) . ' |';
        }

        echo "\n";
    }

    echo $line . "\n";

    if (count($records) === 0) {
        echo "Оказанных услуг не найдено.\n";
    }

} catch (PDOException $e) {
    echo "Ошибка работы с базой данных: " . $e->getMessage() . "\n";
}
