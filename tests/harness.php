<?php

date_default_timezone_set('Asia/Kuala_Lumpur');

const TEST_DATABASE = 'foodloop_test';
const DEMO_PASSWORD = 'FoodLoopDemo123!';

final class Client
{
    public string $body = '';
    public int $code = 0;
    private \CurlHandle $curl;
    private string $token = '';

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $this->get('?mode=login');
    }

    public function get(string $query = ''): string
    {
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        curl_setopt($this->curl, CURLOPT_URL, $this->base . $query);

        return $this->run();
    }

    public function post(array $data): string
    {
        curl_setopt($this->curl, CURLOPT_URL, $this->base);
        curl_setopt($this->curl, CURLOPT_POSTFIELDS, http_build_query($data + ['csrf_token' => $this->token]));

        return $this->run();
    }

    public function login(string $email, string $password = DEMO_PASSWORD): self
    {
        $this->post(['action' => 'login', 'email' => $email, 'password' => $password, 'return_tab' => 'login']);
        $this->get('?tab=home');

        return $this;
    }

    public function signedIn(): bool
    {
        return str_contains($this->get('?tab=home'), 'Sign out');
    }

    private function run(): string
    {
        $this->body = (string) curl_exec($this->curl);
        $this->code = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        if (preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $this->body, $match)) {
            $this->token = $match[1];
        }

        return $this->body;
    }
}

final class Harness
{
    public int $passed = 0;
    public int $failed = 0;
    public PDO $db;
    public string $base;
    public string $workspace;
    private $server = null;

    public function __construct(public string $root)
    {
        $this->workspace = sys_get_temp_dir() . '/foodloop-test-' . bin2hex(random_bytes(4));
    }

    public function config(): array
    {
        return [
            'host' => getenv('FOODLOOP_TEST_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('FOODLOOP_TEST_PORT') ?: 3306),
            'database' => TEST_DATABASE,
            'username' => getenv('FOODLOOP_TEST_USER') ?: 'root',
            'password' => getenv('FOODLOOP_TEST_PASS') ?: '',
            'app_key' => str_repeat('ab', 32),
        ];
    }

    public function connect(?string $database = null): PDO
    {
        $config = $this->config();
        $dsn = "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4"
            . ($database ? ";dbname=$database" : '');
        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");

        return $pdo;
    }

    /** Runs a .sql file against the named database instead of "foodloop". */
    public function runSql(string $file, string $database = TEST_DATABASE): void
    {
        $sql = preg_replace('/CREATE DATABASE.*?;/s', '', file_get_contents($file));
        $sql = preg_replace('/^USE foodloop;/m', '', $sql);
        $pdo = $this->connect($database);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    }

    public function freshDatabase(): void
    {
        $server = $this->connect();
        $server->exec('DROP DATABASE IF EXISTS ' . TEST_DATABASE);
        $server->exec('CREATE DATABASE ' . TEST_DATABASE . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->runSql($this->root . '/database/schema.sql');
        $this->db = $this->connect(TEST_DATABASE);
        $this->php([$this->workspace . '/database/seed_demo_users.php']);
    }

    public function php(array $arguments): string
    {
        $process = proc_open(
            array_merge([PHP_BINARY], $arguments),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException("PHP script failed: $output");
        }

        return $output;
    }

    public function start(): void
    {
        foreach (['app', 'public', 'database', 'vendor'] as $folder) {
            if (!is_dir("{$this->root}/$folder")) {
                throw new RuntimeException("Missing $folder/. Run composer install first.");
            }
            $this->copy("{$this->root}/$folder", "{$this->workspace}/$folder");
        }
        file_put_contents(
            $this->workspace . '/app/config/database.local.php',
            "<?php\n\nreturn " . var_export($this->config(), true) . ";\n"
        );

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $this->base = "http://127.0.0.1:$port/index.php";
        $this->server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $this->workspace . '/public'],
            [1 => ['file', $this->workspace . '/server.log', 'a'], 2 => ['file', $this->workspace . '/server.log', 'a']],
            $pipes
        );
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if ($connection = @fsockopen('127.0.0.1', $port)) {
                fclose($connection);

                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('The test web server did not start.');
    }

    public function stop(): void
    {
        if ($this->server) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }
        try {
            $this->connect()->exec('DROP DATABASE IF EXISTS ' . TEST_DATABASE);
        } catch (PDOException $exception) {
            echo 'Could not reach the test database server: ' . $exception->getMessage() . PHP_EOL;
        }
        $this->remove($this->workspace);
    }

    public function check(string $name, bool $ok): void
    {
        $ok ? $this->passed++ : $this->failed++;
        echo ($ok ? '  ok    ' : '  FAIL  ') . $name . PHP_EOL;
    }

    public function visitor(): Client
    {
        return new Client($this->base);
    }

    /** A signed-in demo account: student, provider, coordinator or admin. */
    public function as(string $role): Client
    {
        return $this->visitor()->login("$role@foodloop.local");
    }

    public function value(string $sql, array $parameters = [])
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchColumn();
    }

    public function userId(string $role): int
    {
        return (int) $this->value('SELECT id FROM users WHERE email = ?', ["$role@foodloop.local"]);
    }

    public static function inputTime(int $offsetSeconds): string
    {
        return date('Y-m-d\TH:i', time() + $offsetSeconds);
    }

    /** Creates a listing through the provider form and returns its id. */
    public function listing(Client $provider, string $title, array $overrides = []): int
    {
        $provider->get('?tab=listings');
        $provider->post($overrides + [
            'action' => 'save_listing', 'return_tab' => 'listings', 'title' => $title,
            'description' => 'Test food', 'allergen_info' => 'nuts', 'pickup_location' => 'Hall',
            'category_id' => $this->value("SELECT id FROM categories WHERE name = 'Meals'"),
            'quantity' => 5, 'pickup_start' => self::inputTime(3600), 'expires_at' => self::inputTime(7200),
            'price_enabled' => '0',
        ]);

        return (int) $this->value('SELECT id FROM listings WHERE title = ?', [$title]);
    }

    /** Reserves food and returns the reservation id (0 when refused). */
    public function reserve(Client $student, int $listingId, int $quantity = 1): int
    {
        $before = (int) $this->value('SELECT COALESCE(MAX(id), 0) FROM reservations');
        $student->get('?tab=explore');
        $student->post(['action' => 'reserve', 'return_tab' => 'explore', 'listing_id' => $listingId, 'quantity' => $quantity]);

        return (int) $this->value('SELECT id FROM reservations WHERE id > ? AND listing_id = ?', [$before, $listingId]);
    }

    private function copy(string $from, string $to): void
    {
        if (!is_dir($to)) {
            mkdir($to, 0700, true);
        }
        foreach (new FilesystemIterator($from) as $item) {
            $target = $to . '/' . $item->getFilename();
            if ($item->isDir()) {
                $this->copy($item->getPathname(), $target);
            } elseif ($item->getFilename() !== 'database.local.php') {
                copy($item->getPathname(), $target);
            }
        }
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (new FilesystemIterator($path) as $item) {
            if ($item->isDir() && !$item->isLink()) {
                $this->remove($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($path);
    }
}
