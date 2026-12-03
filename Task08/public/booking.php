<?php
require __DIR__ . '/db.php';

$errors = [];
$success = '';

$services = $pdo->query('SELECT id, name, duration_minutes, price FROM services ORDER BY name')
                ->fetchAll();

$serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
$date = $_GET['date'] ?? '';
$employeeId = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);

$validServiceIds = array_map('intval', array_column($services, 'id'));
if (!$serviceId || !in_array($serviceId, $validServiceIds, true)) {
    $serviceId = null;
}

$dateObject = DateTime::createFromFormat('!Y-m-d', $date);
if (!$dateObject || $dateObject->format('Y-m-d') !== $date ||
    $date < date('Y-m-d')) {
    $date = '';
}

$masters = $serviceId && $date !== ''
    ? getEligibleMasters($pdo, $serviceId)
    : [];

$validMasterIds = array_map('intval', array_column($masters, 'id'));
if (!$employeeId || !in_array($employeeId, $validMasterIds, true)) {
    $employeeId = null;
}

$slots = ($serviceId && $date !== '' && $employeeId)
    ? getAvailableSlots($pdo, $serviceId, $employeeId, $date)
    : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedServiceId = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT);
    $postedEmployeeId = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);
    $postedDate = $_POST['date'] ?? '';
    $postedTime = $_POST['appointment_time'] ?? '';
    $clientName = trim($_POST['client_name'] ?? '');
    $clientPhone = trim($_POST['client_phone'] ?? '');

    $postedDateObject = DateTime::createFromFormat('!Y-m-d', $postedDate);
    $validDate = $postedDateObject &&
        $postedDateObject->format('Y-m-d') === $postedDate &&
        $postedDate >= date('Y-m-d');

    $postedServiceExists = false;
    foreach ($services as $service) {
        if ((int)$service['id'] === $postedServiceId) {
            $postedServiceExists = true;
            break;
        }
    }

    if (!$postedServiceExists) {
        $errors[] = 'Выбрана неизвестная услуга.';
    }
    if (!$validDate) {
        $errors[] = 'Выберите корректную дату не раньше сегодняшнего дня.';
    }
    if ($clientName === '') {
        $errors[] = 'Введите имя клиента.';
    }

    $postedMasters = $postedServiceExists
        ? getEligibleMasters($pdo, (int)$postedServiceId)
        : [];
    $postedMasterIds = array_map('intval', array_column($postedMasters, 'id'));

    if (!$postedEmployeeId ||
        !in_array($postedEmployeeId, $postedMasterIds, true)) {
        $errors[] = 'Выбранный мастер не оказывает эту услугу.';
    }

    $available = [];
    if (!$errors) {
        $available = getAvailableSlots(
            $pdo,
            (int)$postedServiceId,
            (int)$postedEmployeeId,
            $postedDate
        );

        if (!in_array($postedTime, $available, true)) {
            $errors[] = 'Это время уже недоступно. Обновите список свободного времени.';
        }
    }

    if (!$errors) {
        try {
            $serviceInfoQuery = $pdo->prepare(
                'SELECT price FROM services WHERE id = :id'
            );
            $serviceInfoQuery->execute(['id' => $postedServiceId]);
            $price = (float)$serviceInfoQuery->fetchColumn();

            $pdo->beginTransaction();

            $insertAppointment = $pdo->prepare("
                INSERT INTO appointments
                    (employee_id, client_name, client_phone, appointment_date,
                     appointment_time, status, total_price)
                VALUES
                    (:employee_id, :client_name, :client_phone, :appointment_date,
                     :appointment_time, 'scheduled', :total_price)
            ");
            $insertAppointment->execute([
                'employee_id' => $postedEmployeeId,
                'client_name' => $clientName,
                'client_phone' => $clientPhone !== '' ? $clientPhone : null,
                'appointment_date' => $postedDate,
                'appointment_time' => $postedTime,
                'total_price' => $price
            ]);

            $appointmentId = (int)$pdo->lastInsertId();
            $insertService = $pdo->prepare("
                INSERT INTO appointment_services (appointment_id, service_id)
                VALUES (:appointment_id, :service_id)
            ");
            $insertService->execute([
                'appointment_id' => $appointmentId,
                'service_id' => $postedServiceId
            ]);

            $pdo->commit();
            $success = 'Запись успешно создана. Номер записи: ' . $appointmentId;

            // Сбрасываем параметры формы после успешной записи.
            $serviceId = null;
            $date = '';
            $employeeId = null;
            $masters = [];
            $slots = [];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Не удалось сохранить запись: ' . $exception->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Предварительная запись</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="container">
    <h1>Предварительная запись к мастеру</h1>

    <?php if ($success !== ''): ?>
        <p class="success"><?= e($success) ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="get">
        <label>
            1. Выберите услугу
            <select name="service_id" required>
                <option value="">Выберите услугу</option>
                <?php foreach ($services as $service): ?>
                    <option value="<?= e($service['id']) ?>"
                        <?= $serviceId === (int)$service['id'] ? 'selected' : '' ?>>
                        <?= e($service['name']) ?> —
                        <?= e($service['duration_minutes']) ?> мин.,
                        <?= number_format((float)$service['price'], 2, ',', ' ') ?> руб.
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            2. Выберите дату
            <input type="date" name="date" min="<?= e(date('Y-m-d')) ?>"
                   value="<?= e($date) ?>" required>
        </label>

        <button type="submit">Показать мастеров</button>
    </form>

    <?php if ($serviceId && $date !== ''): ?>
        <form method="get">
            <input type="hidden" name="service_id" value="<?= e($serviceId) ?>">
            <input type="hidden" name="date" value="<?= e($date) ?>">

            <label>
                3. Выберите мастера, оказывающего эту услугу
                <select name="employee_id" required>
                    <option value="">Выберите мастера</option>
                    <?php foreach ($masters as $master): ?>
                        <option value="<?= e($master['id']) ?>"
                            <?= $employeeId === (int)$master['id'] ? 'selected' : '' ?>>
                            <?= e($master['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <button type="submit">Показать свободное время</button>
            <?php if (!$masters): ?>
                <p class="notice">Для этой услуги пока нет мастеров с назначенным графиком и навыками.</p>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if ($serviceId && $date !== '' && $employeeId): ?>
        <?php if ($slots): ?>
            <h2>4. Оформление записи</h2>
            <form method="post">
                <input type="hidden" name="service_id" value="<?= e($serviceId) ?>">
                <input type="hidden" name="employee_id" value="<?= e($employeeId) ?>">
                <input type="hidden" name="date" value="<?= e($date) ?>">

                <label>
                    Доступное время
                    <select name="appointment_time" required>
                        <option value="">Выберите время</option>
                        <?php foreach ($slots as $slot): ?>
                            <option value="<?= e($slot) ?>"><?= e($slot) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    Имя клиента
                    <input type="text" name="client_name" required>
                </label>

                <label>
                    Телефон клиента
                    <input type="tel" name="client_phone">
                </label>

                <button type="submit">Создать запись</button>
            </form>
        <?php else: ?>
            <p class="notice">На выбранную дату у этого мастера нет свободного времени.</p>
        <?php endif; ?>
    <?php endif; ?>

    <a class="back" href="index.php">← На главную</a>
</main>
</body>
</html>
