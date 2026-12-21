<?php

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$servername = "localhost";
$username   = "teacher";
$password   = "";
$dbname     = "dance";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Ошибка подключения: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

$errors  = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $number    = trim($_POST['number']    ?? '');
    $email     = trim($_POST['email']     ?? '');
    // $address   = trim($_POST['address']   ?? '');
    $dir_id    = (int)($_POST['dir_id']   ?? 0);
    $price     = isset($_POST['price']) ? (float)$_POST['price'] : 0.00;

    if ($full_name === '') {
        $errors['full_name'] = "Введите ФИО.";
    }
    if ($number === '') {
        $errors['number'] = "Введите телефон.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Некорректный email.";
    }
    // if ($address === '') {
    //     $errors['address'] = "Введите адрес.";
    // }
    if ($dir_id <= 0) {
        $errors['dir_id'] = "Выберите направление.";
    }
    if ($price < 0) {
        $errors['price'] = "Стоимость не может быть отрицательной.";
    }
    if (empty($_POST['agree'])) {
        $errors['agree'] = "Нужно согласие с правилами.";
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            // 1. Проверяем, что выбранное направление существует
            $stmt = $conn->prepare("SELECT name FROM direction WHERE dir_id = ? LIMIT 1");
            $stmt->bind_param("i", $dir_id);
            $stmt->execute();
            $dirRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$dirRow) {
                throw new RuntimeException("Выбранное направление не найдено.");
            }
            $dirName = $dirRow['name'];

            // 2. Получаем manager_id (NOT NULL в subscription)
            $stmt = $conn->prepare("SELECT manager_id FROM manager ORDER BY manager_id LIMIT 1");
            $stmt->execute();
            $mgrRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($mgrRow) {
                $manager_id = (int)$mgrRow['manager_id'];
            } else {
                // Если менеджеров ещё нет — создаём системного
                $stmt = $conn->prepare("INSERT INTO manager (full_name) VALUES (?)");
                $defaultManagerName = 'Администратор';
                $stmt->bind_param("s", $defaultManagerName);
                $stmt->execute();
                $manager_id = (int)$conn->insert_id;
                $stmt->close();
            }

            // 3. Ищем клиента по номеру телефона, иначе создаём
            $stmt = $conn->prepare("SELECT client_id FROM client WHERE number = ? LIMIT 1");
            $stmt->bind_param("s", $number);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $client_id = (int)$row['client_id'];
                $stmt = $conn->prepare(
                    "UPDATE client SET full_name = ?, email = ?, address = ? WHERE client_id = ?"
                );
                $stmt->bind_param("sssi", $full_name, $email, $address, $client_id);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO client (full_name, number, email, address) VALUES (?, ?, ?, ?)"
                );
                $stmt->bind_param("ssss", $full_name, $number, $email, $address);
                $stmt->execute();
                $client_id = (int)$conn->insert_id;
                $stmt->close();
            }

            // 4. Проверяем, нет ли уже активного абонемента на это направление
            $stmt = $conn->prepare(
                "SELECT 1 FROM subscription WHERE client_id = ? AND dir_id = ? AND status = 'active' LIMIT 1"
            );
            $stmt->bind_param("ii", $client_id, $dir_id);
            $stmt->execute();
            $already = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();

            if ($already) {
                throw new RuntimeException("У вас уже есть активный абонемент на это направление.");
            }

            // 5. Оформляем абонемент
            $sub_name   = "Абонемент: " . $dirName;
            $start_date = date('Y-m-d');

            $stmt = $conn->prepare(
                "INSERT INTO subscription (client_id, manager_id, dir_id, name, start_date, price, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'active')"
            );
            $stmt->bind_param("iiissd", $client_id, $manager_id, $dir_id, $sub_name, $start_date, $price);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $success = true;
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = "Ошибка сохранения: " . $e->getMessage();
        }
    }
}

// Список направлений для выпадающего списка
$courses = [];
$res = $conn->query("SELECT dir_id, name FROM direction ORDER BY name");
if (!$res) {
    die("SQL error: " . $conn->error);
}
$courses = $res->fetch_all(MYSQLI_ASSOC);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Запись на пробное занятие</title>
</head>
<body>
    <h1>Зарегистрируйтесь</h1>
    <section>
        <form method="post" action="">
            <?php if ($success): ?>
                <p class="success">Вы успешно записаны на курс!</p>
            <?php endif; ?>

            <?php if (!empty($errors) && empty($errors['full_name']) && empty($errors['phone'])
                        && empty($errors['email']) && empty($errors['course_id'])
                        && empty($errors['agree'])): ?>
                <p class="err"><?= htmlspecialchars(implode(' ', $errors)) ?></p>
            <?php endif; ?>

            <label>
                ФИО
                <input type="text" name="full_name" placeholder="Иванов Иван Иванович"
                    value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>" required>
            </label>
            <label>
                Телефон
                <input type="tel" name="number" placeholder="+7 (900)-123-45-67"
                    value="<?= htmlspecialchars($_POST['number'] ?? '') ?>" required>
            </label>
            <label>
                Электронная почта
                <input type="email" name="email" placeholder="ivanov123@gmail.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </label>
            <label>
                Направление
                <select name="dir_id" id="dir_id" required>
                    <option value="">Выберите направление</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int)$course['dir_id'] ?>"
                            <?= (isset($_POST['dir_id']) && (int)$_POST['dir_id'] === (int)$course['dir_id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($course['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <input type="checkbox" name="agree" value="1"
                    <?= !empty($_POST['agree']) ? 'checked' : '' ?> required>
                Согласие с правилами школы
            </label>
            <button type="submit">Записаться</button>
        </form>
    </section>
    <h2><a href="../index.html">Вернуться</a></h2>
</body>
</html>