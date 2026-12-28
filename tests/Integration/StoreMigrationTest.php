<?php

namespace Tests\Integration;

use App\Storage\MongoStore;
use App\Storage\SqlStore;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StoreMigrationTest extends TestCase
{
    public function testResumableCopyAndMismatch(): void
    {
        $to = config('database.default');
        if (!in_array($to, ['sqlite', 'pgsql'], true)) {
            $this->markTestSkipped('SQL provider job');
        }
        $source = new MongoStore;
        $target = new SqlStore(DB::connection());
        $family = 'anime_copy_'.bin2hex(random_bytes(4));
        foreach ([1, 2, 3] as $id) {
            $source->upsert($family, 'mal_id', ['mal_id' => $id, 'title' => '東京', 'list' => [null, 1.0, true]]);
        }
        $args = "jikan:migrate-store --family=$family --to=$to --batch=2";
        try {
            $this->artisan($args)->assertSuccessful();
            $this->assertSame(0, $target->count($family));
            $this->artisan($args.' --apply --max-batches=1')->assertExitCode(3);
            $this->assertSame(2, $target->count($family));
            $this->artisan($args.' --apply --resume')->assertSuccessful();
            $this->assertSame(3, $target->count($family));
            $target->upsert($family, 'mal_id', ['mal_id' => 1, 'title' => 'changed']);
            $this->artisan($args.' --verify-only')->assertExitCode(1);
            $this->assertSame('東京', $source->find($family, 'mal_id', 1)['title']);
        } finally {
            $source->query($family)->delete();
            $target->query($family)->delete();
            $target->db->table('jikan_copy_progress')->where('family', $family)->delete();
        }
    }
}
