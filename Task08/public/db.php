<?php
declare(strict_types=1);

$databasePath = __DIR__ . '/../data/sto.db';

try {
    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $exception) {
    exit('Не удалось подключиться к базе данных: ' .
        htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8'));
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function getEligibleMasters(PDO $pdo, int $serviceId): array
{
    $statement = $pdo->prepare("
        SELECT e.id, e.name
        FROM employees e
        JOIN employee_services es ON es.employee_id = e.id
        WHERE e.position = 'Мастер'
          AND e.status = 'active'
          AND es.service_id = :service_id
        ORDER BY e.name
    ");
    $statement->execute(['service_id' => $serviceId]);
    return $statement->fetchAll();
}

/**
 * Возвращает свободные начала записи с шагом 30 минут.
 * Время рассчитывается по графику мастера, длительности услуги
 * и уже существующим незакрытым/завершённым записям.
 */
function getAvailableSlots(PDO $pdo, int $serviceId, int $employeeId, string $date): array
{
    $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dateObject || $dateObject->format('Y-m-d') !== $date ||
        $dateObject->format('Y-m-d') < date('Y-m-d')) {
        return [];
    }

    $serviceQuery = $pdo->prepare(
        'SELECT duration_minutes FROM services WHERE id = :id'
    );
    $serviceQuery->execute(['id' => $serviceId]);
    $serviceDuration = $serviceQuery->fetchColumn();

    if ($serviceDuration === false) {
        return [];
    }
    $serviceDuration = (int)$serviceDuration;

    // PHP: Monday = 1 ... Sunday = 7; в таблице используется та же нумерация.
    $dayOfWeek = (int)$dateObject->format('N');

    $scheduleQuery = $pdo->prepare("
        SELECT start_time, end_time
        FROM schedules
        WHERE employee_id = :employee_id AND day_of_week = :day
        ORDER BY start_time
    ");
    $scheduleQuery->execute([
        'employee_id' => $employeeId,
        'day' => $dayOfWeek
    ]);
    $schedules = $scheduleQuery->fetchAll();

    $busyQuery = $pdo->prepare("
        SELECT a.appointment_time,
               COALESCE(SUM(s.duration_minutes), 0) AS duration_minutes
        FROM appointments a
        LEFT JOIN appointment_services aps ON aps.appointment_id = a.id
        LEFT JOIN services s ON s.id = aps.service_id
        WHERE a.employee_id = :employee_id
          AND a.appointment_date = :appointment_date
          AND a.status <> 'cancelled'
        GROUP BY a.id, a.appointment_time
    ");
    $busyQuery->execute([
        'employee_id' => $employeeId,
        'appointment_date' => $date
    ]);
    $busyAppointments = $busyQuery->fetchAll();

    $slots = [];
    foreach ($schedules as $schedule) {
        $workStart = DateTimeImmutable::createFromFormat('!H:i', substr($schedule['start_time'], 0, 5));
        $workEnd = DateTimeImmutable::createFromFormat('!H:i', substr($schedule['end_time'], 0, 5));

        if (!$workStart || !$workEnd || $workEnd <= $workStart) {
            continue;
        }

        for ($slotStart = $workStart;
             $slotStart->modify('+' . $serviceDuration . ' minutes') <= $workEnd;
             $slotStart = $slotStart->modify('+30 minutes')) {

            $slotEnd = $slotStart->modify('+' . $serviceDuration . ' minutes');
            $isFree = true;

            foreach ($busyAppointments as $appointment) {
                $busyStart = DateTimeImmutable::createFromFormat(
                    '!H:i',
                    substr($appointment['appointment_time'], 0, 5)
                );

                if (!$busyStart) {
                    continue;
                }

                $busyDuration = max(0, (int)$appointment['duration_minutes']);
                $busyEnd = $busyStart->modify('+' . $busyDuration . ' minutes');

                // Два интервала пересекаются, если начало одного раньше конца другого.
                if ($slotStart < $busyEnd && $slotEnd > $busyStart) {
                    $isFree = false;
                    break;
                }
            }

            // Не предлагаем уже прошедшее время на сегодняшний день.
            if ($date === date('Y-m-d') &&
                $slotStart->format('H:i') <= date('H:i')) {
                $isFree = false;
            }

            if ($isFree) {
                $slots[$slotStart->format('H:i')] = $slotStart->format('H:i');
            }
        }
    }

    return array_values($slots);
}
