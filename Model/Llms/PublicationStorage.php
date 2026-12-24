<?php

declare(strict_types=1);

namespace KramKit\SeoSuite\Model\Llms;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use RuntimeException;

/** Current and preceding generations are swapped atomically, including the manifest. */
class PublicationStorage extends SnapshotStorage
{
    private const STATE = 'kramkit_seo_publication_state';
    private const DATA = 'kramkit_seo_publication';

    public function __construct(private readonly Filesystem $files, private readonly ResourceConnection $resources)
    {
        parent::__construct($files);
    }

    public function info(int $storeId, bool $previous = false): ?array
    {
        $db = $this->resources->getConnection();
        $row = $db->fetchRow($db->select()->from($this->resources->getTableName(self::STATE))
            ->where('store_id = ?', $storeId));
        $json = $row[$previous ? 'previous_data' : 'current_data'] ?? null;
        return $json ? json_decode($json, true, 12, JSON_THROW_ON_ERROR) + ['pending' => $row['pending']] : null;
    }

    public function mark(int $storeId): void
    {
        $this->resources->getConnection()->insertOnDuplicate(
            $this->resources->getTableName(self::STATE),
            ['store_id' => $storeId, 'pending' => bin2hex(random_bytes(16))],
            ['pending']
        );
    }

    public function get(int $storeId, bool $previous = false, ?Document $only = null): ?array
    {
        $db = $this->resources->getConnection();
        $meta = $this->info($storeId, $previous);
        if (!$meta) {
            return null;
        }
        $query = $db->select()->from($this->resources->getTableName(self::DATA), ['file_name', 'contents'])
            ->where('store_id = ?', $storeId)->where('version_id = ?', $meta['version'])->order('sequence ASC');
        if ($only !== null) {
            $query->where('file_name = ?', $only->value);
        }
        $documents = [];
        $cursor = $db->query($query);
        while ($row = $cursor->fetch()) {
            $name = $row['file_name'];
            $documents[$name] = ($documents[$name] ?? '') . $row['contents'];
        }
        foreach ($meta['hashes'] as $path => $checksum) {
            if ((!$only || $only->value === $path) &&
                (!isset($documents[$path]) || hash('sha256', $documents[$path]) !== $checksum)) {
                throw new RuntimeException('Invalid LLMS publication checksum.');
            }
        }
        return $meta + ['documents' => $documents];
    }

    public function save(int $storeId, int $created, string $fingerprint, array $documents, ?string $pending = null): void
    {
        $db = $this->resources->getConnection();
        $state = $this->resources->getTableName(self::STATE);
        $data = $this->resources->getTableName(self::DATA);
        $version = bin2hex(random_bytes(16));
        $hashes = array_map(static fn(string $body) => hash('sha256', $body), $documents);
        $json = json_encode(compact('version', 'created', 'fingerprint', 'hashes'), JSON_THROW_ON_ERROR);
        $db->beginTransaction();
        try {
            foreach ($documents as $file => $contents) {
                foreach (self::chunks($contents) as $index => $chunk) {
                    $db->insert($data, [
                        'store_id' => $storeId, 'version_id' => $version, 'file_name' => $file,
                        'sequence' => $index, 'contents' => $chunk
                    ]);
                }
            }
            $old = $db->fetchRow($db->select()->from($state)->where('store_id = ?', $storeId)->forUpdate(true));
            $keep = [$version];
            if (!empty($old['current_data'])) {
                $keep[] = json_decode($old['current_data'], true, 12, JSON_THROW_ON_ERROR)['version'];
            }
            $values = ['current_data' => $json, 'previous_data' => $old['current_data'] ?? null];
            if ($pending !== null && ($old['pending'] ?? null) === $pending) {
                $values['pending'] = null;
            }
            $db->insertOnDuplicate($state, ['store_id' => $storeId] + $values, array_keys($values));
            $db->delete($data, ['store_id = ?' => $storeId, 'version_id NOT IN (?)' => $keep]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function chunks(string $content): \Generator
    {
        for ($offset = 0, $size = strlen($content); $offset < max(1, $size); $offset += 60000) {
            yield substr($content, $offset, 60000);
        }
    }

    public function removeLegacy(int $id): bool
    {
        $old = parent::get($id);
        $current = $this->get($id);
        if (!$old || !$current || array_diff_key($old['documents'], $current['documents'])
            || $old['created'] > $current['created']) {
            return false;
        }
        $dir = $this->files->getDirectoryWrite(\Magento\Framework\App\Filesystem\DirectoryList::VAR_DIR);
        return $dir->delete('kramkit_seo/llms/store-' . $id . '.json');
    }
}
