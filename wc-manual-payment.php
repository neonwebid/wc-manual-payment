<?php
/**
 * Plugin Name: WooCommerce Manual Payment Confirmation
 * Description: Fitur konfirmasi pembayaran manual dengan dashboard admin, notifikasi email, kolom daftar pesanan, dan integrasi detail order.
 * Version: 1.0.0
 * Requires at least: 5.0
 * Tested up to: 6.9
 * Requires PHP: 7.4
 * Author: NeonWebId
 * Author URI: https://neon.web.id
 * Text Domain: wc-manual-payment
 * Requires Plugins: woocommerce
 */


if (!defined('ABSPATH')) {
    exit;
}

class WC_Manual_Payment_Confirmation
{

    /** @var string */
    private string $table_name;

    public function __construct()
    {
        global $wpdb;
        // Menggunakan prefix yang sesuai dengan blog saat ini (Multisite friendly)
        $this->table_name = $wpdb->prefix.'wc_manual_payments';

        // Aktivasi standar
        register_activation_hook(__FILE__, array($this, 'activate'));

        // Hooks
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));

        // Pastikan tabel ada saat admin atau user mengakses fitur (Solusi Multisite Network Activate)
        add_action('plugins_loaded', array($this, 'maybe_create_table'));

        // Frontend Hooks
        add_shortcode('wc_payment_form', array($this, 'render_confirmation_form'));
        add_action('init', array($this, 'handle_form_submission'));

        // Admin Hooks
        add_action('admin_menu', array($this, 'add_admin_pages'));
        add_action('add_meta_boxes', array($this, 'add_order_meta_box'));
        add_action('woocommerce_admin_order_data_after_billing_address',
            array($this, 'display_confirmation_in_admin_order_data'), 10, 1);

        add_filter('manage_edit-shop_order_columns', array($this, 'add_order_list_column'));
        add_action('manage_shop_order_posts_custom_column', array($this, 'render_order_list_column'), 10, 2);

        add_action('init', array($this, 'serve_protected_file'));
        add_filter('woocommerce_settings_tabs_array', array($this, 'add_settings_tab'), 50);
        add_action('woocommerce_settings_tabs_manual_confirmation', array($this, 'settings_tab_content'));
        add_action('woocommerce_update_options_manual_confirmation', array($this, 'update_settings'));

        add_action('woocommerce_thankyou', array($this, 'add_confirmation_button_to_order_page'), 20);
        add_action('woocommerce_view_order', array($this, 'add_confirmation_button_to_order_page'), 20);
    }

    /**
     * Memeriksa apakah tabel sudah ada untuk blog ini, jika belum maka buat.
     * Sangat penting untuk Multisite jika plugin di-Network Activate.
     * * @return void
     */
    public function maybe_create_table(): void
    {
        if (get_option('wcmp_table_version') !== '1.7') {
            $this->activate();
            update_option('wcmp_table_version', '1.7');
        }
    }

    public function enqueue_assets(): void
    {
        wp_enqueue_style(
            'wcmp-styles',
            plugins_url('style.css', __FILE__),
            array(),
            '1.7'
        );
    }

    private function get_upload_dir(): string
    {
        $upload = wp_upload_dir();
        return $upload['basedir'].'/wc_manual_payments';
    }

    public function activate(): void
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Selalu ambil prefix terbaru untuk memastikan site-specific table
        $table = $wpdb->prefix.'wc_manual_payments';

        $sql = "CREATE TABLE IF NOT EXISTS $table (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            order_id bigint(20) NOT NULL,
            customer_id bigint(20) DEFAULT NULL,
            account_name varchar(255) NOT NULL,
            bank_destination varchar(100) NOT NULL,
            amount decimal(15,2) NOT NULL,
            transfer_date date NOT NULL,
            file_name varchar(255) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY  (id),
            KEY order_id (order_id)
        ) $charset_collate;";

        require_once(ABSPATH.'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        $path = $this->get_upload_dir();
        if (!file_exists($path)) {
            wp_mkdir_p($path);
            file_put_contents($path.'/.htaccess', "Deny from all");
        }
    }

    public function display_confirmation_in_admin_order_data(object $order): void
    {
        global $wpdb;
        $data = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $this->table_name WHERE order_id = %d ORDER BY id DESC LIMIT 1",
            $order->get_id()
        ));

        if (!$data) {
            return;
        }

        $view_url = add_query_arg(array(
            'view_payment_proof' => $data->id,
            'nonce'              => wp_create_nonce('view_proof_'.$data->id)
        ), home_url());

        echo '<div class="wcmp-admin-info-box">';
        echo '<h4>Konfirmasi Pembayaran Manual</h4>';
        echo '<p><strong>Nama Pengirim:</strong> '.esc_html($data->account_name).'</p>';
        echo '<p><strong>Ke Bank:</strong> '.esc_html($data->bank_destination).'</p>';
        echo '<p><strong>Nominal:</strong> Rp '.number_format($data->amount, 0, ',', '.').'</p>';
        echo '<p><strong>Tanggal:</strong> '.esc_html($data->transfer_date).'</p>';
        echo '<p><a href="'.esc_url($view_url).'" class="button button-primary" target="_blank">Buka Bukti Transfer</a></p>';
        echo '</div>';
    }

    public function add_admin_pages(): void
    {
        add_submenu_page(
            'woocommerce',
            'Konfirmasi Pembayaran',
            'Konfirmasi Pembayaran',
            'manage_woocommerce',
            'wc-payment-confirmations',
            array($this, 'render_admin_list_page')
        );
    }

    public function render_admin_list_page(): void
    {
        global $wpdb;
        // Menggunakan table name yang sesuai blog saat ini
        $results = $wpdb->get_results("SELECT * FROM $this->table_name ORDER BY created_at DESC LIMIT 100");
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">Riwayat Konfirmasi Pembayaran</h1>
            <hr class="wp-header-end">
            <table class="wp-list-table widefat fixed striped">
                <thead>
                <tr>
                    <th width="80">ID Order</th>
                    <th>Rekening Pengirim</th>
                    <th>Bank Tujuan</th>
                    <th>Nominal</th>
                    <th>Tgl Transfer</th>
                    <th>Tgl Lapor</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($results): foreach ($results as $row):
                    $v_url = add_query_arg(array(
                        'view_payment_proof' => $row->id,
                        'nonce'              => wp_create_nonce('view_proof_'.$row->id)
                    ), home_url());
                    ?>
                    <tr>
                        <td><strong>#<?php echo esc_html($row->order_id); ?></strong></td>
                        <td><?php echo esc_html($row->account_name); ?></td>
                        <td><?php echo esc_html($row->bank_destination); ?></td>
                        <td>Rp <?php echo number_format($row->amount, 0, ',', '.'); ?></td>
                        <td><?php echo esc_html($row->transfer_date); ?></td>
                        <td><?php echo esc_html($row->created_at); ?></td>
                        <td>
                            <a href="<?php echo admin_url('post.php?post='.$row->order_id.'&action=edit'); ?>"
                               class="button button-small">Cek Order</a>
                            <a href="<?php echo esc_url($v_url); ?>" class="button button-small button-primary"
                               target="_blank">Bukti</a>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr>
                        <td colspan="7">Belum ada data konfirmasi di situs ini.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function add_order_list_column(array $columns): array
    {
        $columns['payment_confirmed'] = 'Konfirmasi';
        return $columns;
    }

    public function render_order_list_column(string $column, int $post_id): void
    {
        if ('payment_confirmed' === $column) {
            global $wpdb;
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $this->table_name WHERE order_id = %d LIMIT 1",
                $post_id))) {
                echo '<span class="wcmp-status-badge">✓ Terkirim</span>';
            } else {
                echo '<span class="na-dash">-</span>';
            }
        }
    }

    public function render_confirmation_form(): string
    {
        if (!is_user_logged_in()) {
            return '<p>Silakan login untuk mengirim konfirmasi.</p>';
        }

        ob_start();
        ?>
        <div class="wcmp-form-container">
            <h3>Konfirmasi Pembayaran</h3>
            <?php if (isset($_GET['wcmp_success'])): ?>
                <div class="wcmp-alert wcmp-success-alert">Konfirmasi berhasil dikirim!</div>
            <?php endif; ?>

            <?php if (isset($_GET['wcmp_error'])): ?>
                <div class="wcmp-alert wcmp-error-alert"><?php echo esc_html(urldecode($_GET['wcmp_error'])); ?></div>
            <?php endif; ?>

            <form action="" method="POST" enctype="multipart/form-data">
                <?php wp_nonce_field('wcmp_submit_action', 'wcmp_nonce'); ?>
                <div class="wcmp-form-group">
                    <label>Order ID</label>
                    <input type="number" name="order_id" required
                           value="<?php echo isset($_GET['order_id']) ? absint($_GET['order_id']) : ''; ?>">
                </div>
                <div class="wcmp-form-group">
                    <label>Nama di Rekening Pengirim</label>
                    <input type="text" name="account_name" required>
                </div>
                <div class="wcmp-form-group">
                    <label>Bank Tujuan</label>
                    <select name="bank_destination" required>
                        <option value="BCA">BCA - 12345678</option>
                        <option value="Mandiri">Mandiri - 87654321</option>
                    </select>
                </div>
                <div class="wcmp-form-group">
                    <label>Nominal Transfer (Rp)</label>
                    <input type="number" name="amount" required>
                </div>
                <div class="wcmp-form-group">
                    <label>Tanggal Transfer</label>
                    <input type="date" name="transfer_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="wcmp-form-group">
                    <label>Bukti Transfer (JPG/PNG)</label>
                    <input type="file" name="proof_file" accept="image/*" required>
                </div>
                <button type="submit" name="wcmp_submit" class="wcmp-submit-btn">Kirim Sekarang</button>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public function handle_form_submission(): void
    {
        if (!isset($_POST['wcmp_submit']) || !isset($_POST['wcmp_nonce'])) {
            return;
        }

        if (!wp_verify_nonce($_POST['wcmp_nonce'], 'wcmp_submit_action')) {
            wp_die('Token Expired');
        }

        $order_id = absint($_POST['order_id']);
        $order    = wc_get_order($order_id);
        if (!$order) {
            $this->redirect_error('Order ID tidak ditemukan.');
        }

        $upload_dir = $this->get_upload_dir();

        if (!file_exists($upload_dir)) {
            wp_mkdir_p($upload_dir);
            file_put_contents($upload_dir.'/.htaccess', "Deny from all");
        }

        $file         = $_FILES['proof_file'];
        $ext          = pathinfo($file['name'], PATHINFO_EXTENSION);
        $new_filename = 'proof_'.$order_id.'_'.bin2hex(random_bytes(4)).'.'.$ext;
        $destination  = $upload_dir.'/'.$new_filename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            global $wpdb;
            $inserted = $wpdb->insert($this->table_name, array(
                'order_id'         => $order_id,
                'customer_id'      => get_current_user_id(),
                'account_name'     => sanitize_text_field($_POST['account_name']),
                'bank_destination' => sanitize_text_field($_POST['bank_destination']),
                'amount'           => floatval($_POST['amount']),
                'transfer_date'    => sanitize_text_field($_POST['transfer_date']),
                'file_name'        => $new_filename
            ));

            if ($inserted === false) {
                $this->redirect_error('Gagal menyimpan data ke database. Silakan hubungi admin.');
            }

            $order->add_order_note('Konfirmasi pembayaran diterima via form.');
            wp_mail(
                get_option('admin_email'),
                'Konfirmasi Pembayaran Order #'.$order_id,
                "Order #$order_id telah dikonfirmasi oleh pelanggan."
            );
            wp_redirect(add_query_arg('wcmp_success', '1', get_permalink()));
            exit;
        } else {
            $this->redirect_error('Gagal memindahkan file ke folder: '.$upload_dir);
        }
    }

    public function add_order_meta_box(): void
    {
        add_meta_box(
            'wcmp_mb',
            'Konfirmasi Manual',
            array($this, 'render_meta_box'),
            'shop_order',
            'side'
        );
    }

    public function render_meta_box(object $post): void
    {
        global $wpdb;
        $d = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $this->table_name WHERE order_id = %d ORDER BY id DESC LIMIT 1",
            $post->ID
        ));

        if (!$d) {
            echo 'Data belum masuk.';
            return;
        }

        $vurl = add_query_arg(array(
            'view_payment_proof' => $d->id,
            'nonce'              => wp_create_nonce('view_proof_'.$d->id)
        ), home_url()
        );

        echo '<div class="wcmp-sidebar-data">';
        echo '<strong>'.esc_html($d->account_name).'</strong><br>';
        echo 'Rp '.number_format($d->amount, 0, ',', '.').'<br>';
        echo '<a href="'.esc_url($vurl).'" class="button" target="_blank">Lihat Bukti</a>';
        echo '</div>';
    }

    public function serve_protected_file(): void
    {
        if (!isset($_GET['view_payment_proof']) || !isset($_GET['nonce'])) {
            return;
        }

        $id = absint($_GET['view_payment_proof']);
        if (!wp_verify_nonce($_GET['nonce'], 'view_proof_'.$id)) {
            wp_die('Izin ditolak.');
        }

        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $this->table_name WHERE id = %d", $id));

        if (!$row || (!current_user_can('manage_woocommerce') && get_current_user_id() !== (int) $row->customer_id)) {
            wp_die('Akses Terlarang');
        }

        $path = $this->get_upload_dir().'/'.$row->file_name;
        if (file_exists($path)) {
            header('Content-Type: '.wp_check_filetype($path)['type']);
            readfile($path);
            exit;
        }
    }

    public function add_settings_tab(array $tabs): array
    {
        $tabs['manual_confirmation'] = 'Konfirmasi';
        return $tabs;
    }

    public function settings_tab_content(): void
    {
        woocommerce_admin_fields($this->get_settings());
    }

    public function update_settings(): void
    {
        woocommerce_update_options($this->get_settings());
    }

    public function get_settings(): array
    {
        return array(
            array('title' => 'Pengaturan Konfirmasi', 'type' => 'title', 'id' => 'wcmp_sec'),
            array(
                'title' => 'Halaman Form',
                'id'    => 'wcmp_confirmation_page_id',
                'type'  => 'single_select_page'
            ),
            array('type' => 'sectionend', 'id' => 'wcmp_sec'),
        );
    }

    public function add_confirmation_button_to_order_page(int $order_id): void
    {
        $order = wc_get_order($order_id);
        if (!$order || !in_array($order->get_status(), array('on-hold', 'pending'))) {
            return;
        }

        $pid = get_option('wcmp_confirmation_page_id');
        if (!$pid) {
            return;
        }

        echo '<div class="wcmp-action-box">';
        echo '<a href="'.esc_url(add_query_arg('order_id', $order_id,
                get_permalink($pid))).'" class="button alt wcmp-action-btn">Konfirmasi Pembayaran</a>';
        echo '</div>';
    }

    private function redirect_error(string $msg): void
    {
        wp_redirect(add_query_arg('wcmp_error', urlencode($msg), get_permalink()));
        exit;
    }
}

new WC_Manual_Payment_Confirmation();