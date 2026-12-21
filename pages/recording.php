<?php

$servername = "localhost";
$username   = "teacher";
$password   = "";
$dbname     = "language";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Ошибка подключения: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

$errors  = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone']     ?? '');
    $email     = trim($_POST['email']     ?? '');
    $course_id = (int)($_POST['course_id'] ?? 0);

    if ($full_name === '') {
        $errors['full_name'] = "Введите ФИО.";
    }
    if ($phone === '') {
        $errors['phone'] = "Введите телефон.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Некорректный email.";
    }
    if ($course_id <= 0) {
        $errors['course_id'] = "Выберите курс.";
    }
    if (empty($_POST['agree'])) {
        $errors['agree'] = "Нужно согласие с правилами.";
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT client_id FROM client WHERE phone = ? LIMIT 1");
            $stmt->bind_param("s", $phone);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $client_id = (int)$row['client_id'];
                $stmt = $conn->prepare(
                    "UPDATE client SET full_name = ?, email = ? WHERE client_id = ?"
                );
                $stmt->bind_param("ssi", $full_name, $email, $client_id);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO client (full_name, phone, email) VALUES (?, ?, ?)"
                );
                $stmt->bind_param("sss", $full_name, $phone, $email);
                $stmt->execute();
                $client_id = $conn->insert_id;
                $stmt->close();
            }

            $stmt = $conn->prepare(
                "SELECT 1 FROM record WHERE client_id = ? AND group_id = ? LIMIT 1"
            );
            $stmt->bind_param("ii", $client_id, $course_id);
            $stmt->execute();
            $already = (bool)$stmt->get_result()->fetch_row();
            $stmt->close();

            if ($already) {
                throw new RuntimeException("Вы уже записаны на этот курс.");
            }

            $stmt = $conn->prepare(
            "INSERT INTO record (client_id, course_id, manager_id, group_id)
            VALUES (?, ?, NULL, NULL)"
            );
            $stmt->bind_param("ii", $client_id, $course_id);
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

$courses = [];
$res = $conn->query("SELECT course_id, name FROM course ORDER BY name");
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
        <form>
            <label>
                ФИО
                <input type="text" placeholder="Иванов Иван Иванович">
            </label>
            <label>
                Телефон
                <input type="text" placeholder="+7 (900)-123-45-67">
            </label>
            <label>
                Электронная почта
                <input type="text" placeholder="ivanov123@gmail.com">
            </label>
            <label>
                Услуга
                <select name="service" id="service">
                    <option value="1">Индивидуальные</option>
                    <option value="2">Групповые</option>
                </select>
            </label>
            <label>
                <input type="checkbox">
                Согласие с правилами школы
            </label>
            <button>Записаться</button>
        </form>
    </section>
    <h2><a href="../index.html">Вернуться</a></h2>
</body>
</html>