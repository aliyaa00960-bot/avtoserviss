<?php
session_start();
require_once __DIR__ . '/config.php';

$db = Database::connect();

class Auth
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function login(string $login, string $password): bool
    {
        $q = $this->db->prepare('SELECT * FROM users WHERE login=?');
        $q->execute([$login]);
        $u = $q->fetch(PDO::FETCH_ASSOC);

        if ($u && password_verify($password, $u['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = $u;
            return true;
        }
        return false;
    }

    public function register(array $v): bool
    {
        $q = $this->db->prepare(
            'INSERT INTO users(login,password,fullname,phone,email) VALUES(?,?,?,?,?)'
        );
        return $q->execute([
            $v['login'],
            password_hash($v['password'], PASSWORD_DEFAULT),
            $v['fullname'],
            $v['phone'],
            $v['email']
        ]);
    }
}

$auth = new Auth($db);

function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function go($p)
{
    header("Location: ?page=$p");
    exit;
}

$page    = $_GET['page'] ?? 'home';
$error   = '';
$success = '';

if (isset($_GET['logout'])) {
    session_destroy();
    go('home');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        $v = $_POST;

        if (!preg_match('/^[A-Za-z0-9]{6,}$/', $v['login'] ?? '')) {
            $error = 'Логин: латиница и цифры, минимум 6 символов.';
        } elseif (strlen($v['password'] ?? '') < 8) {
            $error = 'Пароль должен содержать минимум 8 символов.';
        } elseif (!preg_match('/^[А-Яа-яЁё ]+$/u', $v['fullname'] ?? '')) {
            $error = 'Введите ФИО кириллицей.';
        } elseif (!preg_match('/^8\(\d{3}\)\d{3}-\d{2}-\d{2}$/', $v['phone'] ?? '')) {
            $error = 'Телефон: 8(XXX)XXX-XX-XX.';
        } elseif (!filter_var($v['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            $error = 'Введите корректный email.';
        } else {
            try {
                $auth->register($v);
                $success = 'Регистрация завершена. Теперь войдите.';
                $page    = 'login';
            } catch (Throwable $ex) {
                $error = 'Такой логин уже занят.';
            }
        }
    }

    elseif ($action === 'login') {
        if (!$auth->login($_POST['login'] ?? '', $_POST['password'] ?? '')) {
            $error = 'Неверный логин или пароль.';
        } else {
            go(($_SESSION['user']['role'] === 'admin') ? 'admin' : 'account');
        }
    }

    elseif ($action === 'request' && isset($_SESSION['user'])) {
        $services = ['Техническое обслуживание', 'Шиномонтаж', 'Диагностика'];
        $payments = ['При посещении автосервиса', 'Переводом по СБП'];

        $date = $_POST['visit_date'] ?? '';
        $time = $_POST['visit_time'] ?? '';

        $validDate = DateTime::createFromFormat('!Y-m-d', $date);

        if (!in_array($_POST['service'] ?? '', $services, true)) {
            $error = 'Выберите услугу из списка.';
        } elseif (!$validDate || $validDate->format('Y-m-d') !== $date || $date < date('Y-m-d')) {
            $error = 'Укажите корректную дату не ранее сегодняшнего дня.';
        } elseif (!preg_match('/^(?:0[9]|1[0-7]):(?:00|30)$/', $time)) {
            $error = 'Выберите доступное время посещения.';
        } elseif (!in_array($_POST['payment'] ?? '', $payments, true)) {
            $error = 'Выберите способ оплаты.';
        } else {
            $q = $db->prepare(
                'INSERT INTO requests(user_id,service,visit_date,visit_time,payment) VALUES(?,?,?,?,?)'
            );
            $q->execute([
                $_SESSION['user']['id'],
                $_POST['service'],
                $date,
                $time,
                $_POST['payment']
            ]);
            $success = 'Заявка отправлена администратору.';
            $page    = 'account';
        }
    }

    elseif ($action === 'review' && isset($_SESSION['user'])) {
        $review = trim($_POST['review'] ?? '');

        if ($review === '') {
            $error = 'Напишите текст отзыва.';
        } else {
            $q = $db->prepare(
                "UPDATE requests SET review=? WHERE id=? AND user_id=? AND status='Завершено' AND review IS NULL"
            );
            $q->execute([
                $review,
                $_POST['request_id'] ?? 0,
                $_SESSION['user']['id']
            ]);

            if ($q->rowCount()) {
                $success = 'Спасибо за отзыв!';
            } else {
                $error = 'Отзыв можно оставить только после завершения обслуживания.';
            }
            $page = 'account';
        }
    }

    elseif ($action === 'status' && ($_SESSION['user']['role'] ?? '') === 'admin') {
        $allowed = ['Новая', 'Обслуживание назначено', 'Завершено'];

        if (in_array($_POST['status'] ?? '', $allowed, true)) {
            $q = $db->prepare('UPDATE requests SET status=? WHERE id=?');
            $q->execute([
                $_POST['status'],
                $_POST['request_id'] ?? 0
            ]);
            $success = 'Статус заявки обновлён.';
        } else {
            $error = 'Недопустимый статус заявки.';
        }
        $page = 'admin';
    }
}

$user = $_SESSION['user'] ?? null;
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>АвтоСервис — онлайн-запись</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="top">
    <a class="brand" href="?page=home">
        <span class="brandmark">A</span>
        <span>АВТОСЕРВИС</span>
    </a>

    <nav>
        <a href="?page=home">Главная</a>

        <?php if ($user): ?>
            <a href="?page=<?= $user['role'] === 'admin' ? 'admin' : 'account' ?>">
                <?= $user['role'] === 'admin' ? 'Заявки' : 'Мои записи' ?>
            </a>
            <a href="?logout=1">Выйти</a>
        <?php else: ?>
            <a href="?page=login">Войти</a>
            <a class="navbtn" href="?page=register">Регистрация</a>
        <?php endif; ?>
    </nav>
</header>

<main>

<?php if ($error): ?>
    <div class="notice error"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="notice"><?= e($success) ?></div>
<?php endif; ?>

<?php if ($page === 'home'): ?>
    <section class="hero">
        <div>
            <div class="eyebrow">АВТОСЕРВИС/ОНЛАЙН-ЗАПИСЬ</div>
            <h1>Ваш автомобиль<br>в <span class="accent">надёжных руках.</span></h1>
            <p>Запишитесь на обслуживание онлайн — выберите услугу и удобную дату.</p>
            <a class="button" href="?page=<?= $user ? 'booking' : 'register' ?>">Записаться на сервис</a>
        </div>
        <div class="hero-art">
            <img src="assets/hero-auto.webp" alt="Автомобиль в автосервисе" loading="eager">
        </div>
    </section>

    <section class="section">
        <div class="eyebrow">НАШИ УСЛУГИ</div>
        <h2>Всё необходимое для вашего авто</h2>

        <div class="services">
            <article>
                <img class="service-photo" src="assets/mechanic.webp"
                     alt="Мастер автосервиса" loading="lazy">
                <h3>Техническое обслуживание</h3>
                <p>Плановое ТО, замена масла и расходных материалов.</p>
            </article>

            <article>
                <img class="service-photo" src="assets/service-bay.webp"
                     alt="Автомобиль в сервисной зоне" loading="lazy">
                <h3>Шиномонтаж</h3>
                <p>Сезонная смена шин, балансировка и проверка.</p>
            </article>

            <article>
                <img class="service-photo" src="assets/diagnostic.jpg" 
                     alt="Диагностика автомобиля" loading="lazy">
                <h3>Диагностика</h3>
                <p>Комплексная проверка систем автомобиля.</p>
            </article>
        </div>
    </section>

<?php elseif ($page === 'register'): ?>
    <section class="form-wrap">
        <div class="eyebrow">НОВЫЙ КЛИЕНТ</div>
        <h1>Создать аккаунт</h1>
        <p>Заполните данные, чтобы записаться на обслуживание.</p>

        <form method="post">
            <input type="hidden" name="action" value="register">

            <label>Логин</label>
            <input name="login" required minlength="6" pattern="[A-Za-z0-9]+"
                   placeholder="Например, Auto2027">

            <label>Пароль</label>
            <input type="password" name="password" required minlength="8"
                   placeholder="Не менее 8 символов">

            <label>ФИО</label>
            <input name="fullname" required pattern="[А-Яа-яЁё ]+"
                   placeholder="Иванов Иван Иванович">

            <label>Телефон</label>
            <input name="phone" required
                   pattern="8\([0-9]{3}\)[0-9]{3}-[0-9]{2}-[0-9]{2}"
                   placeholder="8(999)123-45-67">

            <label>Email</label>
            <input type="email" name="email" required placeholder="mail@example.ru">

            <button class="button">Создать пользователя</button>
        </form>

        <p class="form-foot">Уже есть аккаунт? <a href="?page=login">Войти</a></p>
    </section>

<?php elseif ($page === 'login'): ?>
    <section class="form-wrap">
        <div class="eyebrow">РАДЫ ВАС ВИДЕТЬ</div>
        <h1>Вход в систему</h1>
        <p>Введите логин и пароль.</p>

        <form method="post">
            <input type="hidden" name="action" value="login">

            <label>Логин</label>
            <input name="login" required>

            <label>Пароль</label>
            <input type="password" name="password" required>

            <button class="button">Войти</button>
        </form>

        <p class="form-foot">Ещё не зарегистрированы?
            <a href="?page=register">Регистрация</a></p>
        <p class="hint">Демо-доступ администратора: Auto2027 / Demo77</p>
    </section>

<?php elseif ($page === 'booking' && $user): ?>
    <section class="form-wrap">
        <div class="eyebrow">ОНЛАЙН-ЗАПИСЬ</div>
        <h1>Новая заявка</h1>

        <form method="post">
            <input type="hidden" name="action" value="request">

            <label>Услуга</label>
            <select name="service" required>
                <option value="">Выберите услугу</option>
                <option>Техническое обслуживание</option>
                <option>Шиномонтаж</option>
                <option>Диагностика</option>
            </select>

            <label>Желаемая дата</label>
            <input type="date" name="visit_date" min="<?= date('Y-m-d') ?>" required>

            <label>Желаемое время</label>
            <select name="visit_time" required>
                <option value="">Выберите время</option>
                <?php foreach ([
                    '09:00','09:30','10:00','10:30','11:00','11:30',
                    '12:00','12:30','13:00','13:30','14:00','14:30',
                    '15:00','15:30','16:00','16:30','17:00'
                ] as $slot): ?>
                    <option><?= e($slot) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Способ оплаты</label>
            <select name="payment" required>
                <option value="">Выберите способ оплаты</option>
                <option>При посещении автосервиса</option>
                <option>Переводом по СБП</option>
            </select>

            <button class="button">Отправить заявку</button>
        </form>
    </section>

<?php elseif ($page === 'account' && $user): ?>
    <section class="page-head">
        <div class="eyebrow">ЛИЧНЫЙ КАБИНЕТ</div>
        <h1>Мои заявки</h1>
        <a class="button" href="?page=booking">Новая запись</a>
    </section>

    <div class="request-list">
        <?php
        $q = $db->prepare('SELECT * FROM requests WHERE user_id=? ORDER BY id DESC');
        $q->execute([$user['id']]);

        foreach ($q as $r):
        ?>
            <article class="request">
                <div class="request-top">
                    <b>Заявка №<?= e($r['id']) ?></b>
                    <span class="status"><?= e($r['status']) ?></span>
                </div>

                <h3><?= e($r['service']) ?></h3>

                <p>
                    Дата: <?= e($r['visit_date']) ?>,
                    время: <?= e(substr($r['visit_time'], 0, 5)) ?> ·
                    Оплата: <?= e($r['payment']) ?>
                </p>

                <?php if ($r['status'] === 'Завершено' && !$r['review']): ?>
                    <form method="post" class="review">
                        <input type="hidden" name="action" value="review">
                        <input type="hidden" name="request_id" value="<?= $r['id'] ?>">

                        <label>Ваш отзыв</label>
                        <textarea name="review" required maxlength="500"
                                  placeholder="Расскажите о качестве обслуживания"></textarea>

                        <button class="button small">Оставить отзыв</button>
                    </form>
                <?php elseif ($r['review']): ?>
                    <p class="review-text">Ваш отзыв: <?= e($r['review']) ?></p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

<?php elseif ($page === 'admin' && ($user['role'] ?? '') === 'admin'): ?>
    <section class="page-head">
        <div class="eyebrow">ПАНЕЛЬ УПРАВЛЕНИЯ</div>
        <h1>Заявки клиентов</h1>
    </section>

    <div class="filters">
        <input id="search" placeholder="Поиск по клиенту или услуге">
        <select id="filter">
            <option value="">Все статусы</option>
            <option>Новая</option>
            <option>Обслуживание назначено</option>
            <option>Завершено</option>
        </select>
    </div>

    <div class="request-list">
        <?php
        $rows = $db->query(
            'SELECT requests.*, users.fullname, users.phone
             FROM requests
             JOIN users ON users.id = requests.user_id
             ORDER BY requests.id DESC'
        );

        foreach ($rows as $r):
        ?>
            <article class="request admin-card"
                     data-status="<?= e($r['status']) ?>"
                     data-search="<?= e(strtolower($r['fullname'] . ' ' . $r['service'])) ?>">

                <div class="request-top">
                    <b>Заявка №<?= e($r['id']) ?></b>
                    <span class="status"><?= e($r['status']) ?></span>
                </div>

                <h3><?= e($r['service']) ?></h3>

                <p>Клиент: <?= e($r['fullname']) ?> · <?= e($r['phone']) ?></p>

                <p>
                    Дата: <?= e($r['visit_date']) ?>,
                    время: <?= e(substr($r['visit_time'], 0, 5)) ?> ·
                    Оплата: <?= e($r['payment']) ?>
                </p>

                <?php if ($r['review']): ?>
                    <p class="review-text">Отзыв: <?= e($r['review']) ?></p>
                <?php endif; ?>

                <form method="post" class="status-form">
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="request_id" value="<?= $r['id'] ?>">

                    <select name="status">
                        <option <?= $r['status'] === 'Новая' ? 'selected' : '' ?>>Новая</option>
                        <option <?= $r['status'] === 'Обслуживание назначено' ? 'selected' : '' ?>>
                            Обслуживание назначено
                        </option>
                        <option <?= $r['status'] === 'Завершено' ? 'selected' : '' ?>>Завершено</option>
                    </select>

                    <button class="button small">Сохранить</button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>


<?php else: ?>
    <section class="form-wrap">
        <h1>Страница недоступна</h1>
        <a href="?page=home">На главную</a>
    </section>
<?php endif; ?>

</main>

<footer>
    <div class="brand">
        <span class="brandmark">A</span>
        <span>АВТОСЕРВИС</span></span>
    </div>
    <span>© 2027 АвтоСервис.РФ</span>
</footer>

<script src="app.js"></script>
</body>
</html>