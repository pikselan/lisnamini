<?php
/**
 * Lapisan database (mysqli) — koneksi tunggal + helper prepared statement.
 * Semua query memakai prepared statement (tidak ada konkatenasi input user).
 */
class Database
{
    private static ?Database $instance = null;
    private mysqli $conn;

    private function __construct()
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $cfg = config('db');
        $host = $cfg['host'] ?? '127.0.0.1';
        $port = (int) ($cfg['port'] ?? 3306);
        $user = $cfg['user'] ?? 'root';
        $pass = $cfg['pass'] ?? '';
        $name = $cfg['name'] ?? 'lisnatel_single';
        $socket = $cfg['socket'] ?? '';

        $conn = mysqli_init();
        $conn->options(MYSQLI_OPT_INT_AND_FLOAT_NATIVE, 1);
        $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

        try {
            if ($socket !== '') {
                $ok = @$conn->real_connect('localhost', $user, $pass, $name, 0, $socket);
            } else {
                $ok = @$conn->real_connect($host, $user, $pass, $name, $port);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Gagal terhubung ke database: ' . $e->getMessage());
        }
        if (!$ok) {
            throw new RuntimeException('Gagal terhubung ke database: ' . mysqli_connect_error());
        }
        $conn->set_charset('utf8mb4');
        $this->conn = $conn;
    }

    public static function instance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public static function reset(): void
    {
        if (self::$instance !== null) {
            try {
                self::$instance->conn->close();
            } catch (Throwable $e) {
                // abaikan
            }
        }
        self::$instance = null;
    }

    public function conn(): mysqli
    {
        return $this->conn;
    }

    /**
     * Jalankan query dengan parameter, kembalikan array baris (assoc).
     * SELECT / SHOW / DESCRIBE. Untuk perintah tanpa hasil gunakan execute().
     */
    public function query(string $sql, array $params = []): array
    {
        if (!$params) {
            // Tanpa parameter → query langsung, hasil dimuat penuh lalu dibebaskan.
            $res = $this->conn->query($sql);
            if ($res === false) {
                throw new RuntimeException('Query gagal: ' . $this->conn->error);
            }
            if (!($res instanceof mysqli_result)) {
                return [];
            }
            $rows = $res->fetch_all(MYSQLI_ASSOC);
            $res->free();
            return $rows;
        }
        // Dengan parameter → prepared statement, baris diambil satu per satu.
        $stmt = $this->run($sql, $params);
        $result = $stmt->get_result();
        $rows = [];
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            $result->free();
        }
        $stmt->close();
        return $rows;
    }

    public function first(string $sql, array $params = []): ?array
    {
        if (!$params) {
            $res = $this->conn->query($sql);
            if ($res === false) {
                throw new RuntimeException('Query gagal: ' . $this->conn->error);
            }
            if (!($res instanceof mysqli_result)) {
                return null;
            }
            $row = $res->fetch_assoc();
            $res->free();
            return $row ?: null;
        }
        $stmt = $this->run($sql, $params);
        $result = $stmt->get_result();
        $row = null;
        if ($result instanceof mysqli_result) {
            $row = $result->fetch_assoc();
            $result->free();
        }
        $stmt->close();
        return $row ?: null;
    }

    public function value(string $sql, array $params = [], $default = null)
    {
        $row = $this->first($sql, $params);
        if (!$row) {
            return $default;
        }
        $val = reset($row);
        return $val === null ? $default : $val;
    }

    /**
     * INSERT / UPDATE / DELETE — kembalikan jumlah baris terpengaruh.
     */
    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->run($sql, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return max(0, (int) $affected);
    }

    private function run(string $sql, array $params): mysqli_stmt
    {
        $stmt = $this->conn->prepare($sql);
        if ($params) {
            $types = '';
            $values = [];
            foreach ($params as $p) {
                if (is_int($p)) {
                    $types .= 'i';
                } elseif (is_float($p)) {
                    $types .= 'd';
                } elseif (is_bool($p)) {
                    $types .= 'i';
                    $p = $p ? 1 : 0;
                } else {
                    $types .= 's';
                }
                $values[] = $p;
            }
            $bindArgs = [$types];
            foreach ($values as $k => $v) {
                $bindArgs[] = &$values[$k];
            }
            if (!call_user_func_array([$stmt, 'bind_param'], $bindArgs)) {
                throw new RuntimeException('Bind parameter gagal: ' . $stmt->error);
            }
        }
        $stmt->execute();
        return $stmt;
    }

    public function lastInsertId(): int
    {
        return (int) $this->conn->insert_id;
    }

    /**
     * INSERT sederhana dari array kolom => nilai.
     */
    public function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $placeholders = implode(',', array_fill(0, count($cols), '?'));
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . $placeholders . ')';
        $this->execute($sql, array_values($data));
        return $this->lastInsertId();
    }

    /**
     * UPDATE sederhana: $data kolom=>nilai, $where klausa (mis. "id = ?"), $whereParams.
     */
    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        if (!$data) {
            return 0;
        }
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = '`' . $col . '` = ?';
        }
        $sql = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        return $this->execute($sql, array_merge(array_values($data), $whereParams));
    }

    /*
     * Kontrol transaksi memakai pernyataan SQL (START TRANSACTION / COMMIT / ROLLBACK)
     * alih-alih method mysqli begin_transaction()/commit()/rollback(). Hasilnya sama
     * di MySQL/MariaDB, tetapi lebih kompatibel lintas environment (termasuk runtime
     * PHP tertentu yang method transaksi mysqli-nya bermasalah).
     */
    public function begin(): void
    {
        $this->conn->query('START TRANSACTION');
    }

    public function commit(): void
    {
        $this->conn->query('COMMIT');
    }

    public function rollback(): void
    {
        try {
            $this->conn->query('ROLLBACK');
        } catch (Throwable $e) {
            // abaikan
        }
    }

    public function tableExists(string $table): bool
    {
        $row = $this->first(
            'SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );
        return ((int) ($row['n'] ?? 0)) > 0;
    }

    /**
     * Apakah error duplikat (1062)?
     */
    public static function isDuplicateError(Throwable $e): bool
    {
        return $e instanceof mysqli_sql_exception && (int) $e->getCode() === 1062;
    }
}
