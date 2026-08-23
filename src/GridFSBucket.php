<?php

declare(strict_types=1);

namespace OpenYam\HyperfMongoDB;

use InvalidArgumentException;
use MongoDB\BSON\Binary;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use OpenYam\HyperfMongoDB\Exception\MongoException;
use Throwable;

final class GridFSBucket
{
    private Collection $files;

    private Collection $chunks;

    private bool $indexesEnsured = false;

    public function __construct(private Connection $connection, private string $bucketName = 'fs', private int $chunkSizeBytes = 261120)
    {
        if ($this->chunkSizeBytes < 1) {
            throw new InvalidArgumentException('GridFS chunk size must be greater than zero.');
        }
        $this->files = $connection->collection($bucketName . '.files');
        $this->chunks = $connection->collection($bucketName . '.chunks');
    }

    /**
     * @param array<mixed> $options
     */
    public function uploadFromStream(string $filename, mixed $source, array $options = []): mixed
    {
        if (! is_resource($source)) {
            throw new InvalidArgumentException('GridFS upload source must be a readable stream resource.');
        }
        $id = $options['_id'] ?? new ObjectId();
        $chunkSize = (int)($options['chunkSizeBytes'] ?? $this->chunkSizeBytes);
        if ($chunkSize < 1) {
            throw new InvalidArgumentException('GridFS chunk size must be greater than zero.');
        }
        if ($this->files->findOne(['_id' => $id]) !== null) {
            throw new MongoException(sprintf('GridFS file [%s] already exists.', (string)$id));
        }
        $this->ensureIndexes();
        $length = 0;
        $number = 0;

        try {
            while (! feof($source)) {
                $data = fread($source, $chunkSize);
                if ($data === false) {
                    throw new MongoException('Unable to read from the GridFS upload stream.');
                }
                if ($data === '') {
                    continue;
                }
                $result = $this->chunks->insertOne(['files_id' => $id, 'n' => $number++, 'data' => new Binary($data, Binary::TYPE_GENERIC)]);
                if (! $result->isAcknowledged()) {
                    throw new MongoException('GridFS chunk insert was not acknowledged.');
                }
                $length += strlen($data);
            }
            $document = [
                '_id' => $id,
                'length' => $length,
                'chunkSize' => $chunkSize,
                'uploadDate' => new UTCDateTime(),
                'filename' => $filename,
            ];
            foreach (['metadata', 'contentType', 'aliases'] as $key) {
                if (array_key_exists($key, $options)) {
                    $document[$key] = $options[$key];
                }
            }
            if (! $this->files->insertOne($document)->isAcknowledged()) {
                throw new MongoException('GridFS file insert was not acknowledged.');
            }

            return $id;
        } catch (Throwable $throwable) {
            $this->chunks->deleteMany(['files_id' => $id]);

            throw $throwable;
        }
    }

    public function downloadToStream(mixed $id, mixed $destination): void
    {
        if (! is_resource($destination)) {
            throw new InvalidArgumentException('GridFS download destination must be a writable stream resource.');
        }
        $id = $this->qualifyId($id);
        $file = $this->files->findOne(['_id' => $id]);
        if ($file === null) {
            throw new MongoException(sprintf('GridFS file [%s] was not found.', (string)$id));
        }
        $written = 0;
        $expectedChunk = 0;
        foreach ($this->chunks->find(['files_id' => $id], ['sort' => ['n' => 1]]) as $chunk) {
            if ((int)($chunk['n'] ?? -1) !== $expectedChunk++) {
                throw new MongoException(sprintf('GridFS file [%s] has a missing or out-of-order chunk.', (string)$id));
            }
            $data = $chunk['data'] instanceof Binary ? $chunk['data']->getData() : (string)$chunk['data'];
            $bytes = fwrite($destination, $data);
            if ($bytes === false || $bytes !== strlen($data)) {
                throw new MongoException('Unable to write the complete GridFS chunk to the destination stream.');
            }
            $written += $bytes;
        }
        if ($written !== (int)($file['length'] ?? 0)) {
            throw new MongoException(sprintf('GridFS file [%s] length does not match its chunks.', (string)$id));
        }
    }

    public function delete(mixed $id): void
    {
        $id = $this->qualifyId($id);
        $this->chunks->deleteMany(['files_id' => $id]);
        $result = $this->files->deleteOne(['_id' => $id]);
        if ($result->getDeletedCount() === 0) {
            throw new MongoException(sprintf('GridFS file [%s] was not found.', (string)$id));
        }
    }

    public function rename(mixed $id, string $filename): void
    {
        $id = $this->qualifyId($id);
        $result = $this->files->updateOne(['_id' => $id], ['$set' => ['filename' => $filename]]);
        if ($result->getMatchedCount() === 0) {
            throw new MongoException(sprintf('GridFS file [%s] was not found.', (string)$id));
        }
    }

    /**
     * @param array<mixed> $filter
     * @param array<mixed> $options
     * @return array<mixed>
     */
    public function find(array $filter = [], array $options = []): array
    {
        return $this->files->find($filter, $options);
    }

    private function qualifyId(mixed $id): mixed
    {
        return is_string($id) && preg_match('/^[a-f0-9]{24}$/i', $id) ? new ObjectId($id) : $id;
    }

    private function ensureIndexes(): void
    {
        if ($this->indexesEnsured) {
            return;
        }
        $this->files->createIndex(['filename' => 1, 'uploadDate' => 1], ['name' => 'filename_1_uploadDate_1']);
        $this->chunks->createIndex(['files_id' => 1, 'n' => 1], ['name' => 'files_id_1_n_1', 'unique' => true]);
        $this->indexesEnsured = true;
    }
}
