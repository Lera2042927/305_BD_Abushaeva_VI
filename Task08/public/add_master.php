<?php
require __DIR__ . '/db.php';

$errors = [];
$success = '';

$servicesQuery = $pdo->query('SELECT id, name FROM services ORDER BY name');
$services = $servicesQuery->fetchAll();

$name = '';
$phone = '';
$email = '';
$hireDate = date('Y-m-d');
$salaryPercentage = '25';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $hireDate = $_POST['hire_date'] ?? '';
    $salaryPercentage = $_POST['salary_percentage'] ?? '';
    $selectedServices = $_POST['services'] ?? [];

    if ($name === '') {
        $errors[] = 'Введите ФИО мастера.';
    }
    if ($hireDate === '' || !DateTime::createFromFormat('Y-m-d', $hireDate)) {
        $errors[] = 'Укажите корректную дату приёма на работу.';
    }
    if (!is_numeric($salaryPercentage) ||
        (float)$salaryPercentage < 0 || (float)$salaryPercentage > 100) {
        $errors[] = 'Процент оплаты должен быть от 0 до 100.';
    }
    if (!is_array($selectedServices) || count($selectedServices) === 0) {
        $errors[] = 'Выберите хотя бы одну услугу.';
    }

    $validServiceIds = array_map('intval', array_column($services, 'id'));
    $selectedServiceIds = [];
    if (is_array($selectedServices)) {
        foreach ($selectedServices as $serviceId) {
            if (filter_var($serviceId, FILTER_VALIDATE_INT) !== false &&
                in_array((int)$serviceId, $validServiceIds, true)) {
                $selectedServiceIds[] = (int)$serviceId;
            }
        }
    }

    if (!$selectedServiceIds) {
        $errors[] = 'Выбранные услуги некорректны.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $insertMaster = $pdo->prepare("
                INSERT INTO employees
                    (name, position, hire_date, salary_percentage, status, phone, email)
                VALUES
                    (:name, 'Мастер', :hire_date, :salary_percentage, 'active', :phone, :email)
            ");
            $insertMaster->execute([
                'name' => $name,
                'hire_date' => $hireDate,
                'salary_percentage' => (float)$salaryPercentage,
                'phone' => $phone !== '' ? $phone : null,
                'email' => $email !== '' ? $email : null
            ]);

            $masterId = (int)$pdo->lastInsertId();
            $insertRelation = $pdo->prepare("
                INSERT INTO employee_services (employee_id, service_id)
                VALUES (:employee_id, :service_id)
            ");

            foreach (array_unique($selectedServiceIds) as $serviceId) {
                $insertRelation->execute([
                    'employee_id' => $masterId,
                    'service_id' => $serviceId
                ]);
            }

            $pdo->commit();
            $success = 'Мастер успешно добавлен.';
            $name = $phone = $email = '';
            $hireDate = date('Y-m-d');
            $salaryPercentage = '25';
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Не удалось сохранить мастера: ' . $exception->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Добавление мастера</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="container">
    <h1>Добавление мастера</h1>

    <?php if ($success !== ''): ?>
        <p class="success"><?= e($success) ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <label>
            ФИО мастера
            <input type="text" name="name" value="<?= e($name) ?>" required>
        </label>

        <label>
            Телефон
            <input type="tel" name="phone" value="<?= e($phone) ?>">
        </label>

        <label>
            Электронная почта
            <input type="email" name="email" value="<?= e($email) ?>">
        </label>

        <label>
            Дата приёма на работу
            <input type="date" name="hire_date" value="<?= e($hireDate) ?>" required>
        </label>

        <label>
            Процент оплаты
            <input type="number" name="salary_percentage" min="0" max="100"
                   step="0.1" value="<?= e($salaryPercentage) ?>" required>
        </label>

        <fieldset>
            <legend>Услуги, которые выполняет мастер</legend>
            <div class="checkbox-list">
                <?php foreach ($services as $service): ?>
                    <label>
                        <input type="checkbox" name="services[]"
                               value="<?= e($service['id']) ?>">
                        <?= e($service['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <button type="submit">Сохранить мастера</button>
    </form>

    <a class="back" href="index.php">← На главную</a>
</main>
</body>
</html>
