<?php

namespace App\Storage;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

final class SqlStore implements DocumentStore
{
    public function __construct(public readonly Connection $db) {}

    public function pg(): bool
    {
        return $this->db->getDriverName() === 'pgsql';
    }

    public function query(string $family): Builder
    {
        if (is_subclass_of($family, Model::class)) {
            return $family::query();
        }
        $builder = new DocumentQuery($this->db);

        return $builder->from($family);
    }

    public function find(string $family, string $key, int|string $id): ?array
    {
        $row = $this->query($family)->where($key, $id)->first();

        return $row === null ? null : (array) $row;
    }

    public function findMany(string $family, string $key, array $ids): iterable
    {
        foreach ($this->query($family)->whereIn($key, $ids)->get() as $row) {
            yield (array) $row;
        }
    }

    public function upsert(string $family, string $key, array $document): void
    {
        $id = $document[$key] ?? throw new \InvalidArgumentException('Missing key');
        $this->write($family, $key.':'.$id, $document);
    }

    public function count(string $family): int
    {
        return $this->db->table('jikan_documents')->where('family', $family)->count();
    }

    public function expire(string $family, string $field, int $before): void
    {
        $this->query($family)->where($field, '<', $before)->delete();
    }

    public function scan(string $family, bool $freshnessOnly = false): iterable
    {
        $query = $this->db->table('jikan_documents')->where('family', $family);
        if ($freshnessOnly) {
            $query->select('identity')->selectRaw($this->pg()
                ? "json_build_object('mal_id',payload->'mal_id','modifiedAt',payload->'modifiedAt','updated_at',payload->'updated_at') AS payload"
                : "json_object('mal_id',json_extract(payload,'$.mal_id'),'modifiedAt',json_extract(payload,'$.modifiedAt'),'updated_at',json_extract(payload,'$.updated_at')) AS payload");
        }
        $rows = $freshnessOnly ? $query->lazyById(500, 'identity') : $query->orderBy('identity')->cursor();
        foreach ($rows as $row) {
            yield self::decode($row->payload);
        }
    }

    /** @return array<string,mixed> */
    public static function decode(string $raw): array
    {
        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function normalize(mixed $item): mixed
    {
        if ($item instanceof UTCDateTime) {
            return $item->toDateTime()->format('Y-m-d\TH:i:s.u\Z');
        }
        if ($item instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($item)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        }
        if ($item instanceof ObjectId) {
            return (string) $item;
        }
        if ($item instanceof \BackedEnum) {
            return $item->value;
        }
        if ($item instanceof \JsonSerializable) {
            return self::normalize($item->jsonSerialize());
        }
        if (is_array($item)) {
            return array_map(self::normalize(...), $item);
        }

        return $item;
    }

    /** @param array<string,mixed> $data */
    public static function identity(string $family, array $data): string
    {
        if (in_array($family, ['anime', 'manga', 'people', 'characters', 'producers', 'magazines', 'clubs', 'users', 'profiles'], true) && isset($data['mal_id'])) {
            return 'mal_id:'.$data['mal_id'];
        }
        foreach (['request_hash', 'mal_id', '_id', 'id'] as $key) {
            if (isset($data[$key])) {
                return $key.':'.$data[$key];
            }
        }

        return '_id:'.bin2hex(random_bytes(12));
    }

    /** @param array<string,mixed> $data */
    public function write(string $family, string $identity, array $data): string
    {
        $data = self::normalize($data);
        $data['_id'] ??= substr(hash('sha256', $family.'|'.$identity), 0, 24);
        $terms = [];
        foreach (['title', 'title_english', 'title_japanese', 'title_synonyms', 'titles', 'name', 'name_kanji', 'nicknames', 'username', 'synopsis', 'excerpt'] as $key) {
            if (isset($data[$key])) {
                foreach (Arr::flatten((array) $data[$key]) as $v) {
                    if (is_string($v)) {
                        $terms[] = $v;
                    }
                }
            }
        }
        $this->db->table('jikan_documents')->upsert([[
            'family' => $family, 'identity' => $identity, 'payload' => json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE),
            'terms' => implode(' ', $terms),
        ]], ['family', 'identity'], ['payload', 'terms']);

        return (string) $data['_id'];
    }
}
