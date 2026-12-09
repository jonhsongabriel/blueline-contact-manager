
<?php
if (!defined('ABSPATH')) {
    exit;
}

class BCM_Database {

    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . 'bcm_submissions';
    }

    public static function install() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            last_name VARCHAR(150) NOT NULL,
            first_name VARCHAR(150) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            email VARCHAR(190) NOT NULL DEFAULT '',
            request_type VARCHAR(80) NOT NULL,
            recipient VARCHAR(190) NOT NULL,
            message LONGTEXT NOT NULL,
            accepted TINYINT(1) NOT NULL DEFAULT 0,
            submitted_at DATETIME NOT NULL,
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            email_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            message_status VARCHAR(20) NOT NULL DEFAULT 'nouveau',
            extra_data LONGTEXT NULL,
            form_id VARCHAR(80) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY submitted_at (submitted_at),
            KEY request_type (request_type),
            KEY email_status (email_status),
            KEY message_status (message_status)
        ) {$charset_collate};";

        dbDelta($sql);

        update_option('bcm_db_version', BCM_DB_VERSION);
    }

    public static function insert($data) {
        global $wpdb;

        $result = $wpdb->insert(
            self::table_name(),
            array(
                'last_name'     => $data['last_name'],
                'first_name'    => $data['first_name'],
                'phone'         => $data['phone'],
                'email'         => $data['email'],
                'request_type'  => $data['request_type'],
                'recipient'     => $data['recipient'],
                'message'       => $data['message'],
                'accepted'      => 1,
                'submitted_at'  => $data['submitted_at'],
                'ip_address'    => isset($data['ip_address']) ? $data['ip_address'] : '',
                'user_agent'    => isset($data['user_agent']) ? substr($data['user_agent'], 0, 255) : '',
                'email_status'  => 'pending',
                'message_status'=> 'nouveau',
                'extra_data'    => isset($data['custom']) && is_array($data['custom'])
                    ? wp_json_encode($data['custom'])
                    : '',
                'form_id'       => isset($data['form_id']) ? substr($data['form_id'], 0, 80) : '',
            ),
            array(
                '%s', '%s', '%s', '%s', '%s',
                '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s'
            )
        );

        return $result ? (int) $wpdb->insert_id : false;
    }

    /**
     * Purge des demandes plus anciennes que la durée définie
     * dans les réglages (0 = désactivé).
     */
    public static function purge_old() {
        global $wpdb;

        $days = (int) BCM_Settings::get('retention_days');

        if ($days <= 0) {
            return 0;
        }

        $table = self::table_name();

        return $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table}
                 WHERE submitted_at < DATE_SUB(NOW(), INTERVAL %d DAY)
                 AND message_status = 'traite'",
                $days
            )
        );
    }

    public static function update_recipient($id, $recipient) {
        global $wpdb;

        return $wpdb->update(
            self::table_name(),
            array('recipient' => $recipient, 'email_status' => 'pending'),
            array('id' => absint($id)),
            array('%s', '%s'),
            array('%d')
        );
    }

    public static function update_email_status($id, $status) {
        global $wpdb;

        $wpdb->update(
            self::table_name(),
            array('email_status' => $status),
            array('id' => absint($id)),
            array('%s'),
            array('%d')
        );
    }

    public static function update_message_status($id, $status) {
        global $wpdb;

        $allowed = array('nouveau', 'en_cours', 'traite');

        if (!in_array($status, $allowed, true)) {
            return false;
        }

        return $wpdb->update(
            self::table_name(),
            array('message_status' => $status),
            array('id' => absint($id)),
            array('%s'),
            array('%d')
        );
    }

    public static function delete_submission($id) {
        global $wpdb;

        return $wpdb->delete(
            self::table_name(),
            array('id' => absint($id)),
            array('%d')
        );
    }

    private static function build_conditions($filters, &$values) {
        global $wpdb;

        $conditions = array();

        if (!empty($filters['search'])) {
            $search = '%' . $wpdb->esc_like($filters['search']) . '%';

            $conditions[] = '(last_name LIKE %s
                OR first_name LIKE %s
                OR email LIKE %s
                OR phone LIKE %s)';

            $values[] = $search;
            $values[] = $search;
            $values[] = $search;
            $values[] = $search;
        }

        if (!empty($filters['request_type'])) {
            $conditions[] = 'request_type = %s';
            $values[] = $filters['request_type'];
        }

        if (!empty($filters['message_status'])) {
            $conditions[] = 'message_status = %s';
            $values[] = $filters['message_status'];
        }

        return $conditions;
    }

    public static function get_submissions($limit = 100, $offset = 0, $filters = array()) {
        global $wpdb;

        $limit = max(1, min(500, absint($limit)));
        $offset = max(0, absint($offset));
        $values = array();

        $conditions = self::build_conditions($filters, $values);
        $table = self::table_name();

        $sql = "SELECT * FROM {$table}";

        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY submitted_at DESC, id DESC LIMIT %d OFFSET %d';

        $values[] = $limit;
        $values[] = $offset;

        return $wpdb->get_results(
            $wpdb->prepare($sql, $values)
        );
    }

    public static function get_submission($id) {
        global $wpdb;

        $table = self::table_name();

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                absint($id)
            )
        );
    }

    public static function count_submissions($filters = array()) {
        global $wpdb;

        $values = array();
        $conditions = self::build_conditions($filters, $values);
        $table = self::table_name();

        $sql = "SELECT COUNT(*) FROM {$table}";

        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        if (!empty($values)) {
            $sql = $wpdb->prepare($sql, $values);
        }

        return (int) $wpdb->get_var($sql);
    }

    public static function count_by_status($status) {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM " . self::table_name() . "
                 WHERE message_status = %s",
                $status
            )
        );
    }
}
