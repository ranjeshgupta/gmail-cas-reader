<?php
namespace VRO;

use Google\Service\Gmail;

class EmailFetcher
{
    private Gmail $gmail;

    // Source detection map: keyword → label
    private const SOURCE_MAP = [
        'camsonline' => 'CAMS',
        'kfintech'   => 'KFinTech',
        'karvy'      => 'KFinTech',
        'nsdl'       => 'NSDL',
        'cdsl'       => 'CDSL',
        'bsestarmf'  => 'BSE_STAR_MF',
    ];

    public function __construct(Gmail $gmail)
    {
        $this->gmail = $gmail;
    }

    /**
     * Build Gmail search query from .env filter config.
     */
    public function buildQuery(int $daysBack): string
    {
        $domains  = array_filter(array_map('trim', explode(',', $_ENV['FILTER_FROM_DOMAINS'] ?? '')));
        $subjects = array_filter(array_map('trim', explode(',', $_ENV['FILTER_SUBJECTS'] ?? '')));
        $after    = date('Y/m/d', strtotime("-{$daysBack} days"));

        $parts = [];
        if ($domains)  { $parts[] = '(' . implode(' OR ', array_map(fn($d) => "from:{$d}", $domains)) . ')'; }
        if ($subjects) { $parts[] = '(' . implode(' OR ', array_map(fn($s) => "subject:\"{$s}\"", $subjects)) . ')'; }
        $parts[] = "after:{$after}";

        return implode(' ', $parts);
    }

    /**
     * Fetch and parse all matching emails.
     * Returns array of normalized email records.
     */
    public function fetch(int $daysBack = 30): array
    {
        $query  = $this->buildQuery($daysBack);
        $msgIds = $this->listMessageIds($query);
        $emails = [];

        foreach ($msgIds as $msgId) {
            $email = $this->parseMessage($msgId);
            if ($email) { $emails[] = $email; }
        }

        return $emails;
    }

    // ── Private ──────────────────────────────────────────────────────────────

    private function listMessageIds(string $query, int $limit = 50): array
    {
        $params = ['q' => $query, 'maxResults' => min($limit, 100)];
        $res    = $this->gmail->users_messages->listUsersMessages('me', $params);
        return array_map(fn($m) => $m->getId(), $res->getMessages() ?? []);
    }

    private function parseMessage(string $msgId): ?array
    {
        $message    = $this->gmail->users_messages->get('me', $msgId, ['format' => 'full']);
        $headers    = $this->extractHeaders($message);
        $attachment = $this->extractFirstAttachment($message);

        return [
            'gmail_msg_id'    => $msgId,
            'from_email'      => $headers['from'],
            'subject'         => $headers['subject'],
            'email_date'      => $headers['date'],
            'attachment_name' => $attachment['filename'],
            'attachment_size' => $attachment['size'],
            'mime_type'       => $attachment['mime_type'],
            'source'          => $this->detectSource($headers['from']),
        ];
    }

    private function extractHeaders($message): array
    {
        $map = [];
        foreach ($message->getPayload()->getHeaders() as $h) {
            $map[strtolower($h->getName())] = $h->getValue();
        }
        return [
            'from'    => $map['from']    ?? '',
            'subject' => $map['subject'] ?? '',
            'date'    => $map['date']    ?? '',
        ];
    }

    private function extractFirstAttachment($message): array
    {
        $result = ['filename' => '', 'size' => 0, 'mime_type' => ''];
        $this->walkParts($message->getPayload()->getParts() ?? [], $result);
        return $result;
    }

    private function walkParts(array $parts, array &$result): void
    {
        foreach ($parts as $part) {
            if (str_starts_with($part->getMimeType() ?? '', 'multipart') && $part->getParts()) {
                $this->walkParts($part->getParts(), $result);
                continue;
            }

            $filename = $part->getFilename() ?? '';
            $body     = $part->getBody();
            $size     = $body ? (int)$body->getSize() : 0;

            if ($filename && $size > 0) {
                $result = [
                    'filename'  => $filename,
                    'size'      => $size,
                    'mime_type' => $part->getMimeType() ?? '',
                ];
                return;
            }
        }
    }

    private function detectSource(string $from): string
    {
        $from = strtolower($from);
        foreach (self::SOURCE_MAP as $keyword => $label) {
            if (str_contains($from, $keyword)) { return $label; }
        }
        return 'UNKNOWN';
    }
}
