<?php
/**
 * Plugin Name: Kurbatov Dev – Order Management
 * Description: Информационная система учёта заказов для агентства разработки ПО. Позволяет управлять заказами, этапами, сотрудниками и отчётами.
 * Version: 1.0
 * Author: Kurbatov Dev
 * Text Domain: kurbatov-om
 */

// Защита от прямого доступа
if (!defined('ABSPATH')) {
    exit;
}

// Константы плагина
define('KOM_VERSION', '1.0');
define('KOM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KOM_PLUGIN_URL', plugin_dir_url(__FILE__));

// Подключение необходимых файлов (если нужно разделять, но для простоты всё в одном)
// Создание таблиц при активации
register_activation_hook(__FILE__, 'kom_install_tables');

function kom_install_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    $table_clients = $wpdb->prefix . 'kurbatov_clients';
    $table_employees = $wpdb->prefix . 'kurbatov_employees';
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $table_stages = $wpdb->prefix . 'kurbatov_order_stages';
    $table_tasks = $wpdb->prefix . 'kurbatov_tasks';

    $sql_clients = "CREATE TABLE IF NOT EXISTS $table_clients (
        id INT NOT NULL AUTO_INCREMENT,
        name VARCHAR(200) NOT NULL,
        contact_info TEXT,
        PRIMARY KEY (id)
    ) $charset_collate;";

    $sql_employees = "CREATE TABLE IF NOT EXISTS $table_employees (
        id INT NOT NULL AUTO_INCREMENT,
        full_name VARCHAR(150) NOT NULL,
        position VARCHAR(50) NOT NULL,
        PRIMARY KEY (id),
        INDEX idx_position (position)
    ) $charset_collate;";

    $sql_orders = "CREATE TABLE IF NOT EXISTS $table_orders (
        id INT NOT NULL AUTO_INCREMENT,
        client_id INT NOT NULL,
        description TEXT,
        start_date DATE NOT NULL,
        deadline DATE NOT NULL,
        status VARCHAR(20) NOT NULL,
        completion_date DATE NULL,
        PRIMARY KEY (id),
        FOREIGN KEY (client_id) REFERENCES $table_clients(id) ON DELETE RESTRICT,
        INDEX idx_client_id (client_id),
        INDEX idx_status (status),
        INDEX idx_deadline (deadline)
    ) $charset_collate;";

    $sql_stages = "CREATE TABLE IF NOT EXISTS $table_stages (
        id INT NOT NULL AUTO_INCREMENT,
        order_id INT NOT NULL,
        employee_id INT NOT NULL,
        stage_type VARCHAR(100) NOT NULL,
        status VARCHAR(20) NOT NULL,
        planned_completion DATE NOT NULL,
        actual_completion DATE NULL,
        PRIMARY KEY (id),
        FOREIGN KEY (order_id) REFERENCES $table_orders(id) ON DELETE CASCADE,
        FOREIGN KEY (employee_id) REFERENCES $table_employees(id) ON DELETE RESTRICT,
        INDEX idx_order_id (order_id),
        INDEX idx_employee_id (employee_id),
        INDEX idx_status (status),
        INDEX idx_planned_completion (planned_completion)
    ) $charset_collate;";

    $sql_tasks = "CREATE TABLE IF NOT EXISTS $table_tasks (
        id INT NOT NULL AUTO_INCREMENT,
        stage_id INT NOT NULL,
        description TEXT NOT NULL,
        planned_deadline DATE NOT NULL,
        actual_completion DATE NULL,
        PRIMARY KEY (id),
        FOREIGN KEY (stage_id) REFERENCES $table_stages(id) ON DELETE CASCADE,
        INDEX idx_stage_id (stage_id),
        INDEX idx_planned_deadline (planned_deadline)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_clients);
    dbDelta($sql_employees);
    dbDelta($sql_orders);
    dbDelta($sql_stages);
    dbDelta($sql_tasks);
}

// Добавление меню в админку
add_action('admin_menu', 'kom_add_admin_menu');

function kom_add_admin_menu() {
    add_menu_page(
        'Учёт заказов',
        'Учёт заказов',
        'manage_options',
        'kom-dashboard',
        'kom_orders_page',
        'dashicons-clipboard',
        25
    );

    add_submenu_page(
        'kom-dashboard',
        'Все заказы',
        'Все заказы',
        'manage_options',
        'kom-dashboard',
        'kom_orders_page'
    );

    add_submenu_page(
        'kom-dashboard',
        'Добавить заказ',
        'Добавить заказ',
        'manage_options',
        'kom-add-order',
        'kom_add_order_page'
    );

    add_submenu_page(
        'kom-dashboard',
        'История заказов',
        'История',
        'manage_options',
        'kom-history',
        'kom_history_page'
    );

    add_submenu_page(
        'kom-dashboard',
        'Сотрудники',
        'Сотрудники',
        'manage_options',
        'kom-employees',
        'kom_employees_page'
    );

    add_submenu_page(
        'kom-dashboard',
        'Отчёты',
        'Отчёты',
        'manage_options',
        'kom-reports',
        'kom_reports_page'
    );
}

// Регистрация скриптов и стилей
add_action('admin_enqueue_scripts', 'kom_enqueue_scripts');

function kom_enqueue_scripts($hook) {
    if (strpos($hook, 'kom-') === false) {
        return;
    }
    wp_enqueue_style('kom-admin-style', KOM_PLUGIN_URL . 'admin-style.css', [], KOM_VERSION);
    wp_enqueue_script('kom-admin-script', KOM_PLUGIN_URL . 'admin-script.js', [], KOM_VERSION, true);
}

// --- Страница "Все заказы" (текущие) ---
function kom_orders_page() {
    global $wpdb;
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $table_clients = $wpdb->prefix . 'kurbatov_clients';

    // Получение параметров фильтрации
    $filter_client = isset($_GET['client']) ? intval($_GET['client']) : 0;
    $filter_status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
    $filter_start_from = isset($_GET['start_from']) ? sanitize_text_field($_GET['start_from']) : '';
    $filter_start_to = isset($_GET['start_to']) ? sanitize_text_field($_GET['start_to']) : '';

    $where = "WHERE o.status != 'завершён' AND o.status != 'отменён'";
    if ($filter_client) {
        $where .= $wpdb->prepare(" AND o.client_id = %d", $filter_client);
    }
    if ($filter_status) {
        $where .= $wpdb->prepare(" AND o.status = %s", $filter_status);
    }
    if ($filter_start_from) {
        $where .= $wpdb->prepare(" AND o.start_date >= %s", $filter_start_from);
    }
    if ($filter_start_to) {
        $where .= $wpdb->prepare(" AND o.start_date <= %s", $filter_start_to);
    }

    $query = "SELECT o.*, c.name as client_name FROM $table_orders o 
              JOIN $table_clients c ON o.client_id = c.id
              $where ORDER BY o.deadline ASC";
    $orders = $wpdb->get_results($query);

    // Список клиентов для фильтра
    $clients = $wpdb->get_results("SELECT id, name FROM $table_clients ORDER BY name");
    ?>
    <div class="wrap">
        <h1>Текущие заказы</h1>
        <form method="get" style="margin-bottom:20px;">
            <input type="hidden" name="page" value="kom-dashboard">
            <select name="client">
                <option value="0">Все клиенты</option>
                <?php foreach ($clients as $c): ?>
                    <option value="<?php echo $c->id; ?>" <?php selected($filter_client, $c->id); ?>><?php echo esc_html($c->name); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status">
                <option value="">Все статусы</option>
                <option value="в работе" <?php selected($filter_status, 'в работе'); ?>>в работе</option>
                <option value="приостановлен" <?php selected($filter_status, 'приостановлен'); ?>>приостановлен</option>
            </select>
            <input type="date" name="start_from" value="<?php echo esc_attr($filter_start_from); ?>" placeholder="Дата начала с">
            <input type="date" name="start_to" value="<?php echo esc_attr($filter_start_to); ?>" placeholder="по">
            <button type="submit" class="button">Применить фильтр</button>
            <a href="?page=kom-dashboard" class="button">Сбросить</a>
        </form>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr><th>ID</th><th>Клиент</th><th>Описание</th><th>Дата начала</th><th>Срок сдачи</th><th>Статус</th><th>Действия</th></tr>
            </thead>
            <tbody>
                <?php if ($orders): foreach ($orders as $order):
                    $row_class = '';
                    if (strtotime($order->deadline) < time() && $order->status != 'завершён') $row_class = 'kom-overdue';
                    elseif (strtotime($order->deadline) < time() + 3*86400 && $order->status != 'завершён') $row_class = 'kom-urgent';
                ?>
                    <tr class="<?php echo $row_class; ?>">
                        <td><?php echo $order->id; ?></td>
                        <td><?php echo esc_html($order->client_name); ?></td>
                        <td><?php echo esc_html(substr($order->description, 0, 50)); ?>...</td>
                        <td><?php echo $order->start_date; ?></td>
                        <td><?php echo $order->deadline; ?></td>
                        <td><?php echo $order->status; ?></td>
                        <td>
                            <a href="?page=kom-add-order&id=<?php echo $order->id; ?>" class="button button-small">Редактировать</a>
                            <a href="?page=kom-add-order&id=<?php echo $order->id; ?>&tab=stages" class="button button-small">Этапы</a>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7">Нет активных заказов.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

// --- Страница истории заказов ---
function kom_history_page() {
    global $wpdb;
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $table_clients = $wpdb->prefix . 'kurbatov_clients';

    $filter_client = isset($_GET['client']) ? intval($_GET['client']) : 0;
    $filter_status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
    $where = "WHERE 1=1";
    if ($filter_client) $where .= $wpdb->prepare(" AND o.client_id = %d", $filter_client);
    if ($filter_status) $where .= $wpdb->prepare(" AND o.status = %s", $filter_status);
    $orders = $wpdb->get_results("SELECT o.*, c.name as client_name FROM $table_orders o JOIN $table_clients c ON o.client_id = c.id $where ORDER BY o.id DESC");
    $clients = $wpdb->get_results("SELECT id, name FROM $table_clients ORDER BY name");
    ?>
    <div class="wrap">
        <h1>История заказов</h1>
        <form method="get" style="margin-bottom:20px;">
            <input type="hidden" name="page" value="kom-history">
            <select name="client"><option value="0">Все клиенты</option><?php foreach($clients as $c): ?><option value="<?php echo $c->id; ?>" <?php selected($filter_client, $c->id); ?>><?php echo esc_html($c->name); ?></option><?php endforeach; ?></select>
            <select name="status"><option value="">Все статусы</option><option value="завершён" <?php selected($filter_status, 'завершён'); ?>>завершён</option><option value="отменён" <?php selected($filter_status, 'отменён'); ?>>отменён</option></select>
            <button type="submit" class="button">Фильтр</button>
            <a href="?page=kom-history" class="button">Сбросить</a>
        </form>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>ID</th><th>Клиент</th><th>Описание</th><th>Дата начала</th><th>Срок сдачи</th><th>Статус</th><th>Дата завершения</th></tr></thead>
            <tbody><?php foreach($orders as $order): ?><tr><td><?php echo $order->id; ?></td><td><?php echo esc_html($order->client_name); ?></td><td><?php echo esc_html(substr($order->description,0,50)); ?></td><td><?php echo $order->start_date; ?></td><td><?php echo $order->deadline; ?></td><td><?php echo $order->status; ?></td><td><?php echo $order->completion_date ?: '—'; ?></td></tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php
}

// --- Страница добавления/редактирования заказа + управление этапами ---
function kom_add_order_page() {
    global $wpdb;
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $table_clients = $wpdb->prefix . 'kurbatov_clients';
    $table_employees = $wpdb->prefix . 'kurbatov_employees';
    $table_stages = $wpdb->prefix . 'kurbatov_order_stages';

    $order_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $is_edit = $order_id > 0;
    $order = $is_edit ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_orders WHERE id = %d", $order_id)) : null;

    // При редактировании получаем имя клиента для отображения в текстовом поле
    $client_name = '';
    if ($is_edit && $order) {
        $client = $wpdb->get_row($wpdb->prepare("SELECT name FROM $table_clients WHERE id = %d", $order->client_id));
        $client_name = $client ? $client->name : '';
    }

    // Обработка сохранения заказа
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kom_save_order'])) {
        $client_name_input = sanitize_text_field($_POST['client_name']);
        if (empty($client_name_input)) {
            echo '<div class="notice notice-error"><p>Укажите название клиента.</p></div>';
        } else {
            // Ищем или создаём клиента
            $existing_client = $wpdb->get_row($wpdb->prepare("SELECT id FROM $table_clients WHERE name = %s", $client_name_input));
            if ($existing_client) {
                $client_id = $existing_client->id;
            } else {
                $wpdb->insert($table_clients, ['name' => $client_name_input, 'contact_info' => '']);
                $client_id = $wpdb->insert_id;
            }

            $description = sanitize_textarea_field($_POST['description']);
            $start_date = sanitize_text_field($_POST['start_date']);
            $deadline = sanitize_text_field($_POST['deadline']);
            $status = sanitize_text_field($_POST['status']);
            if ($is_edit) {
                $wpdb->update($table_orders, [
                    'client_id' => $client_id,
                    'description' => $description,
                    'start_date' => $start_date,
                    'deadline' => $deadline,
                    'status' => $status
                ], ['id' => $order_id]);
                echo '<div class="notice notice-success"><p>Заказ обновлён!</p></div>';
                // Перезагружаем данные
                $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_orders WHERE id = %d", $order_id));
                $client = $wpdb->get_row($wpdb->prepare("SELECT name FROM $table_clients WHERE id = %d", $client_id));
                $client_name = $client ? $client->name : '';
            } else {
                $wpdb->insert($table_orders, [
                    'client_id' => $client_id,
                    'description' => $description,
                    'start_date' => $start_date,
                    'deadline' => $deadline,
                    'status' => $status
                ]);
                $order_id = $wpdb->insert_id;
                echo '<div class="notice notice-success"><p>Заказ создан! Теперь можно добавить этапы.</p></div>';
                $is_edit = true;
                $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_orders WHERE id = %d", $order_id));
                $client_name = $client_name_input;
            }
        }
    }

    // Обработка сохранения этапов
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kom_save_stages']) && $order_id) {
        // удалим старые этапы (перезапись)
        $wpdb->delete($table_stages, ['order_id' => $order_id]);
        $stage_types = $_POST['stage_type'] ?? [];
        $employee_ids = $_POST['employee_id'] ?? [];
        $planned_dates = $_POST['planned_completion'] ?? [];
        for ($i = 0; $i < count($stage_types); $i++) {
            if (empty($stage_types[$i]) || empty($employee_ids[$i]) || empty($planned_dates[$i])) continue;
            $wpdb->insert($table_stages, [
                'order_id' => $order_id,
                'employee_id' => intval($employee_ids[$i]),
                'stage_type' => sanitize_text_field($stage_types[$i]),
                'status' => 'назначен',
                'planned_completion' => sanitize_text_field($planned_dates[$i])
            ]);
        }
        echo '<div class="notice notice-success"><p>Этапы сохранены!</p></div>';
    }

    // Получение списка сотрудников
    $employees = $wpdb->get_results("SELECT id, full_name, position FROM $table_employees ORDER BY position, full_name");
    $existing_stages = $order_id ? $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_stages WHERE order_id = %d", $order_id)) : [];
    // Список клиентов для datalist
    $all_clients = $wpdb->get_results("SELECT name FROM $table_clients ORDER BY name");
    ?>
    <div class="wrap">
        <h1><?php echo $is_edit ? 'Редактирование заказа' : 'Новый заказ'; ?></h1>
        <form method="post">
            <h2>Основная информация</h2>
            <table class="form-table">
                <tr>
                    <th><label for="client_name">Клиент</label></th>
                    <td>
                        <input type="text" name="client_name" id="client_name" list="clients-datalist" value="<?php echo esc_attr($client_name); ?>" required style="width: 100%;">
                        <datalist id="clients-datalist">
                            <?php foreach ($all_clients as $c): ?>
                                <option value="<?php echo esc_attr($c->name); ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <p class="description">Введите название клиента. Если клиент новый, он будет автоматически добавлен.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="description">Описание</label></th>
                    <td><textarea name="description" id="description" rows="4" cols="50"><?php echo esc_textarea($order?$order->description:''); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="start_date">Дата начала</label></th>
                    <td><input type="date" name="start_date" id="start_date" value="<?php echo $order?$order->start_date:''; ?>" required></td>
                </tr>
                <tr>
                    <th><label for="deadline">Срок сдачи</label></th>
                    <td><input type="date" name="deadline" id="deadline" value="<?php echo $order?$order->deadline:''; ?>" required></td>
                </tr>
                <tr>
                    <th><label for="status">Статус</label></th>
                    <td>
                        <select name="status" id="status">
                            <option value="в работе" <?php selected($order?$order->status:'в работе', 'в работе'); ?>>в работе</option>
                            <option value="приостановлен" <?php selected($order?$order->status:'', 'приостановлен'); ?>>приостановлен</option>
                            <option value="завершён" <?php selected($order?$order->status:'', 'завершён'); ?>>завершён</option>
                            <option value="отменён" <?php selected($order?$order->status:'', 'отменён'); ?>>отменён</option>
                        </select>
                    </td>
                </tr>
            </table>
            <?php wp_nonce_field('kom_save_order', 'kom_order_nonce'); ?>
            <input type="submit" name="kom_save_order" class="button-primary" value="Сохранить заказ">
        </form>

        <?php if ($is_edit): ?>
        <hr>
        <h2>Этапы заказа</h2>
        <form method="post" id="kom-stages-form">
            <div id="kom-stages-container">
                <?php if ($existing_stages): foreach ($existing_stages as $idx => $stage): ?>
                    <div class="kom-stage-row" style="border:1px solid #ccc; padding:10px; margin-bottom:10px;">
                        <label>Тип этапа: <input type="text" name="stage_type[]" value="<?php echo esc_attr($stage->stage_type); ?>" required></label>
                        <label>Ответственный: <select name="employee_id[]" required>
                            <option value="">Выберите</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?php echo $emp->id; ?>" <?php selected($stage->employee_id, $emp->id); ?>><?php echo esc_html($emp->full_name . ' (' . $emp->position . ')'); ?></option>
                            <?php endforeach; ?>
                        </select></label>
                        <label>Плановая дата: <input type="date" name="planned_completion[]" value="<?php echo $stage->planned_completion; ?>" required></label>
                        <button type="button" class="button kom-remove-stage">Удалить</button>
                    </div>
                <?php endforeach; else: ?>
                    <div class="kom-stage-row" style="border:1px solid #ccc; padding:10px; margin-bottom:10px;">
                        <label>Тип этапа: <input type="text" name="stage_type[]" placeholder="Например: Дизайн" required></label>
                        <label>Ответственный: <select name="employee_id[]" required><option value="">Выберите</option><?php foreach($employees as $emp): ?><option value="<?php echo $emp->id; ?>"><?php echo esc_html($emp->full_name.' ('.$emp->position.')'); ?></option><?php endforeach; ?></select></label>
                        <label>Плановая дата: <input type="date" name="planned_completion[]" required></label>
                        <button type="button" class="button kom-remove-stage">Удалить</button>
                    </div>
                <?php endif; ?>
            </div>
            <button type="button" id="kom-add-stage" class="button">Добавить этап</button>
            <input type="submit" name="kom_save_stages" class="button-primary" value="Сохранить этапы">
        </form>
        <?php endif; ?>
    </div>
    <?php
}

// --- Управление сотрудниками (CRUD) ---
function kom_employees_page() {
    global $wpdb;
    $table_employees = $wpdb->prefix . 'kurbatov_employees';
    // Добавление
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kom_add_employee'])) {
        $full_name = sanitize_text_field($_POST['full_name']);
        $position = sanitize_text_field($_POST['position']);
        if ($full_name && $position) {
            $wpdb->insert($table_employees, ['full_name' => $full_name, 'position' => $position]);
            echo '<div class="notice notice-success"><p>Сотрудник добавлен.</p></div>';
        }
    }
    // Удаление
    if (isset($_GET['delete']) && intval($_GET['delete'])) {
        $id = intval($_GET['delete']);
        // проверим, нет ли этапов
        $table_stages = $wpdb->prefix . 'kurbatov_order_stages';
        $used = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table_stages WHERE employee_id = %d", $id));
        if ($used) {
            echo '<div class="notice notice-error"><p>Нельзя удалить сотрудника, он назначен на этапы.</p></div>';
        } else {
            $wpdb->delete($table_employees, ['id' => $id]);
            echo '<div class="notice notice-success"><p>Сотрудник удалён.</p></div>';
        }
    }
    $employees = $wpdb->get_results("SELECT * FROM $table_employees ORDER BY position, full_name");
    ?>
    <div class="wrap">
        <h1>Сотрудники</h1>
        <form method="post" style="margin-bottom:20px;">
            <input type="text" name="full_name" placeholder="ФИО" required>
            <select name="position" required>
                <option value="">Должность</option>
                <option value="дизайнер">Дизайнер</option>
                <option value="программист">Программист</option>
                <option value="SEO">SEO</option>
                <option value="маркетолог">Маркетолог</option>
            </select>
            <button type="submit" name="kom_add_employee" class="button-primary">Добавить</button>
        </form>
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>ID</th><th>ФИО</th><th>Должность</th><th>Действия</th></tr></thead>
            <tbody><?php foreach($employees as $e): ?><tr><td><?php echo $e->id; ?></td><td><?php echo esc_html($e->full_name); ?></td><td><?php echo $e->position; ?></td><td><a href="?page=kom-employees&delete=<?php echo $e->id; ?>" onclick="return confirm('Удалить?')" class="button button-small">Удалить</a></td></tr><?php endforeach; ?></tbody>
        </table>
    </div>
    <?php
}

// --- Отчёты ---
function kom_reports_page() {
    $report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'stages';
    ?>
    <div class="wrap">
        <h1>Отчёты</h1>
        <ul class="subsubsub">
            <li><a href="?page=kom-reports&report_type=stages" <?php echo $report_type=='stages'?'class="current"':''; ?>>По этапам</a> | </li>
            <li><a href="?page=kom-reports&report_type=client" <?php echo $report_type=='client'?'class="current"':''; ?>>По клиенту</a> | </li>
            <li><a href="?page=kom-reports&report_type=period" <?php echo $report_type=='period'?'class="current"':''; ?>>По периоду</a></li>
        </ul>
        <?php
        if ($report_type == 'stages') kom_report_stages();
        elseif ($report_type == 'client') kom_report_client();
        elseif ($report_type == 'period') kom_report_period();
        ?>
    </div>
    <?php
}

function kom_report_stages() {
    global $wpdb;
    $table_stages = $wpdb->prefix . 'kurbatov_order_stages';
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $table_employees = $wpdb->prefix . 'kurbatov_employees';
    $employee_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : 0;
    $date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
    $date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
    $where = "WHERE 1=1";
    if ($employee_id) $where .= $wpdb->prepare(" AND e.id = %d", $employee_id);
    if ($date_from) $where .= $wpdb->prepare(" AND s.planned_completion >= %s", $date_from);
    if ($date_to) $where .= $wpdb->prepare(" AND s.planned_completion <= %s", $date_to);
    $query = "SELECT s.*, o.description as order_desc, e.full_name as employee_name 
              FROM $table_stages s 
              JOIN $table_orders o ON s.order_id = o.id 
              JOIN $table_employees e ON s.employee_id = e.id 
              $where ORDER BY s.planned_completion";
    $stages = $wpdb->get_results($query);
    $employees = $wpdb->get_results("SELECT id, full_name FROM $table_employees");
    ?>
    <form method="get">
        <input type="hidden" name="page" value="kom-reports">
        <input type="hidden" name="report_type" value="stages">
        <select name="employee_id"><option value="0">Все сотрудники</option><?php foreach($employees as $e): ?><option value="<?php echo $e->id; ?>" <?php selected($employee_id, $e->id); ?>><?php echo esc_html($e->full_name); ?></option><?php endforeach; ?></select>
        <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>" placeholder="Дата с">
        <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>" placeholder="Дата по">
        <button type="submit" class="button">Сформировать</button>
        <button type="button" onclick="window.print()" class="button">Версия для печати</button>
    </form>
    <table class="wp-list-table widefat fixed striped">
        <thead><tr><th>Заказ</th><th>Тип этапа</th><th>Сотрудник</th><th>Статус</th><th>Плановая дата</th><th>Фактическая</th></tr></thead>
        <tbody><?php foreach($stages as $s): ?><tr><td><?php echo esc_html($s->order_desc); ?></td><td><?php echo $s->stage_type; ?></td><td><?php echo $s->employee_name; ?></td><td><?php echo $s->status; ?></td><td><?php echo $s->planned_completion; ?></td><td><?php echo $s->actual_completion ?: '—'; ?></td></tr><?php endforeach; ?></tbody>
    </table>
    <?php
}

function kom_report_client() {
    global $wpdb;
    $table_clients = $wpdb->prefix . 'kurbatov_clients';
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $client_id = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;
    $orders = [];
    if ($client_id) {
        $orders = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_orders WHERE client_id = %d ORDER BY id DESC", $client_id));
    }
    $clients = $wpdb->get_results("SELECT id, name FROM $table_clients ORDER BY name");
    ?>
    <form method="get">
        <input type="hidden" name="page" value="kom-reports">
        <input type="hidden" name="report_type" value="client">
        <select name="client_id"><option value="0">Выберите клиента</option><?php foreach($clients as $c): ?><option value="<?php echo $c->id; ?>" <?php selected($client_id, $c->id); ?>><?php echo esc_html($c->name); ?></option><?php endforeach; ?></select>
        <button type="submit" class="button">Сформировать</button>
    </form>
    <?php if ($client_id && $orders): ?>
        <table class="wp-list-table widefat fixed striped"><thead><tr><th>ID</th><th>Описание</th><th>Дата начала</th><th>Срок сдачи</th><th>Статус</th><th>Дата завершения</th></tr></thead><tbody><?php foreach($orders as $o): ?><tr><td><?php echo $o->id; ?></td><td><?php echo esc_html($o->description); ?></td><td><?php echo $o->start_date; ?></td><td><?php echo $o->deadline; ?></td><td><?php echo $o->status; ?></td><td><?php echo $o->completion_date ?: '—'; ?></td></tr><?php endforeach; ?></tbody></table>
    <?php elseif ($client_id): ?>
        <p>У этого клиента нет заказов.</p>
    <?php endif;
}

function kom_report_period() {
    global $wpdb;
    $table_orders = $wpdb->prefix . 'kurbatov_orders';
    $date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
    $date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
    $group_by = isset($_GET['group_by']) ? $_GET['group_by'] : 'month';
    $orders = [];
    if ($date_from && $date_to) {
        if ($group_by == 'month') {
            $orders = $wpdb->get_results($wpdb->prepare("SELECT DATE_FORMAT(start_date, '%%Y-%%m') as period, COUNT(*) as total FROM $table_orders WHERE start_date BETWEEN %s AND %s GROUP BY period", $date_from, $date_to));
        } else {
            $orders = $wpdb->get_results($wpdb->prepare("SELECT DATE_FORMAT(start_date, '%%Y-%%u') as period, COUNT(*) as total FROM $table_orders WHERE start_date BETWEEN %s AND %s GROUP BY period", $date_from, $date_to));
        }
    }
    ?>
    <form method="get">
        <input type="hidden" name="page" value="kom-reports">
        <input type="hidden" name="report_type" value="period">
        <input type="date" name="date_from" value="<?php echo esc_attr($date_from); ?>" required>
        <input type="date" name="date_to" value="<?php echo esc_attr($date_to); ?>" required>
        <select name="group_by"><option value="month" <?php selected($group_by,'month'); ?>>По месяцам</option><option value="week" <?php selected($group_by,'week'); ?>>По неделям</option></select>
        <button type="submit" class="button">Сформировать</button>
    </form>
    <?php if ($orders): ?>
        <table class="wp-list-table widefat fixed striped"><thead><tr><th>Период</th><th>Количество заказов</th></tr></thead><tbody><?php foreach($orders as $row): ?><tr><td><?php echo $row->period; ?></td><td><?php echo $row->total; ?></td></tr><?php endforeach; ?></tbody></table>
    <?php endif;
}