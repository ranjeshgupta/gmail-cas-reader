<?php
namespace VRO;

use Predis\Client as Redis;

class Storage
{
    private string $csvFile;
    private Redis $redis;
    private string $queueKey;

    private const COLUMNS = [
        'id', 'gmail_msg_id', 'from_email', 'subject', 'email_date',
        'attachment_name', 'attachment_size', 'mime_type', 'source',
        'redis_pushed', 'fetched_at',
    ];

    public function __construct()
    {
        $this->csvFile  = BASE_PATH . '/storage/emails.csv';
        @mkdir(dirname($this->csvFile), 0755, true);

        $params = [
            'scheme'   => 'tcp',
            'host'     => $_ENV['REDIS_HOST'] ?? '127.0.0.1',
            'port'     => (int)($_ENV['REDIS_PORT'] ?? 6379),
            'database' => (int)($_ENV['REDIS_DB'] ?? 0),
        ];
        if (!empty($_ENV['REDIS_PASSWORD'])) { $params['password'] = $_ENV['REDIS_PASSWORD']; }

        $this->redis    = new Redis($params);
        $this->queueKey = $_ENV['REDIS_QUEUE_KEY'] ?? 'portfolio:cas:queue';
    }

    /**
     * Append an email record. Returns true if newly inserted, false if duplicate.
     * Deduplicates by gmail_msg_id.
     */
    public function upsertEmail(array $email): bool
    {
        $rows = $this->readAll();
        foreach ($rows as $row) {
            if ($row['gmail_msg_id'] === $email['gmail_msg_id']) { return false; }
        }

        $lastId                = count($rows) ? (int)end($rows)['id'] : 0;
        $email['id']           = $lastId + 1;
        $email['redis_pushed'] = 0;
        $email['fetched_at']   = date('Y-m-d H:i:s');

        $this->appendRow($email);
        return true;
    }

    /**
     * Push email to Redis queue and mark it as pushed in the CSV.
     */
    public function pushToRedis(array $email): void
    {
        $payload = json_encode([
            'job_id'       => uniqid('cas_', true),
            'gmail_msg_id' => $email['gmail_msg_id'],
            'source'       => $email['source'],
            'from'         => $email['from_email'],
            'subject'      => $email['subject'],
            'attachment'   => $email['attachment_name'],
            'size_bytes'   => $email['attachment_size'],
            'queued_at'    => date('c'),
        ]);

        $this->redis->lpush($this->queueKey, [$payload]);
        $this->updateField($email['gmail_msg_id'], 'redis_pushed', '1');
    }

    /**
     * Re-push a specific record to Redis by its CSV row id.
     */
    public function repushById(int $id): bool
    {
        foreach ($this->readAll() as $row) {
            if ((int)$row['id'] === $id) {
                $this->pushToRedis($row);
                return true;
            }
        }
        return false;
    }

    /** Fetch emails with optional filters, newest first, capped at 500. */
    public function listEmails(array $filters = []): array
    {
        $rows = array_reverse($this->readAll());

        if (!empty($filters['source'])) {
            $rows = array_values(array_filter($rows, fn($r) => $r['source'] === $filters['source']));
        }
        if (isset($filters['pushed']) && $filters['pushed'] !== '') {
            $rows = array_values(array_filter($rows, fn($r) => (string)$r['redis_pushed'] === (string)$filters['pushed']));
        }
        if (!empty($filters['q'])) {
            $q    = strtolower($filters['q']);
            $rows = array_values(array_filter($rows, fn($r) =>
                str_contains(strtolower($r['subject']), $q) ||
                str_contains(strtolower($r['from_email']), $q)
            ));
        }

        return array_slice($rows, 0, 500);
    }

    public function getStats(): array
    {
        $rows   = $this->readAll();
        $pushed = count(array_filter($rows, fn($r) => (int)$r['redis_pushed'] === 1));
        return [
            'total'       => count($rows),
            'pushed'      => $pushed,
            'queue_depth' => (int)$this->redis->llen($this->queueKey),
        ];
    }

    public function getSources(): array
    {
        $sources = array_unique(array_column($this->readAll(), 'source'));
        sort($sources);
        return array_values($sources);
    }

    // ── Private ──────────────────────────────────────────────────────────────

    private function readAll(): array
    {
        if (!file_exists($this->csvFile) || filesize($this->csvFile) === 0) { return []; }

        $rows = [];
        $fh   = fopen($this->csvFile, 'r');
        fgetcsv($fh); // skip header row
        while (($line = fgetcsv($fh)) !== false) {
            if (count($line) === count(self::COLUMNS)) {
                $rows[] = array_combine(self::COLUMNS, $line);
            }
        }
        fclose($fh);
        return $rows;
    }

    private function appendRow(array $email): void
    {
        $isNew = !file_exists($this->csvFile) || filesize($this->csvFile) === 0;
        $fh    = fopen($this->csvFile, 'a');
        if ($isNew) { fputcsv($fh, self::COLUMNS); }
        fputcsv($fh, array_map(fn($col) => $email[$col] ?? '', self::COLUMNS));
        fclose($fh);
    }

    private function updateField(string $gmailMsgId, string $field, string $value): void
    {
        $rows = $this->readAll();
        foreach ($rows as &$row) {
            if ($row['gmail_msg_id'] === $gmailMsgId) { $row[$field] = $value; }
        }
        $this->writeAll($rows);
    }

    private function writeAll(array $rows): void
    {
        $fh = fopen($this->csvFile, 'w');
        fputcsv($fh, self::COLUMNS);
        foreach ($rows as $row) {
            fputcsv($fh, array_map(fn($col) => $row[$col] ?? '', self::COLUMNS));
        }
        fclose($fh);
    }
}
