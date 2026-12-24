<?php

namespace Tests\Feature\Billing;

use App\Billing\PlanCatalog;
use App\Models\Plan;
use App\Models\PlanVersion;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tests\BillingTestCase;

class PlanCacheTest extends BillingTestCase
{
    private PlanCatalog $catalog;

    private Plan $plan;

    private int $versionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = app(PlanCatalog::class);
        $this->plan = $this->plan();
        $this->versionId = $this->plan->currentVersion->id;
    }

    public function test_a_miss_reads_the_database_and_a_hit_does_not(): void
    {
        $this->assertGreaterThan(0, $this->queriesDuring(fn () => $this->lookUp()));
        $this->assertSame(0, $this->queriesDuring(fn () => $this->lookUp()));
        $this->assertSame(300_000, $this->catalog->current($this->plan->id)->basePriceMinor);
    }

    public function test_a_new_price_is_visible_immediately(): void
    {
        $this->lookUp();

        $this->catalog->update($this->plan, null, ['base_price_minor' => 400_000]);

        $this->assertSame(400_000, $this->catalog->current($this->plan->id)->basePriceMinor);
        $this->assertSame(300_000, $this->catalog->version($this->versionId)->basePriceMinor);
    }

    public function test_saving_the_models_directly_clears_the_cache_too(): void
    {
        $this->lookUp();

        $this->plan->update(['name' => 'Renamed']);
        $this->assertSame('Renamed', $this->catalog->current($this->plan->id)->planName);
        $this->assertSame('Renamed', $this->catalog->version($this->versionId)->planName);

        $this->plan->currentVersion->replicate()->fill(['version' => 2, 'included_units' => 5])->save();
        $this->assertSame(5, $this->catalog->current($this->plan->id)->includedUnits);
    }

    public function test_deleting_clears_the_cache(): void
    {
        $this->lookUp();

        PlanVersion::findOrFail($this->versionId)->delete();
        $this->plan->delete();

        $this->assertThrows(fn () => $this->catalog->version($this->versionId), ModelNotFoundException::class);
        $this->assertThrows(fn () => $this->catalog->current($this->plan->id), ModelNotFoundException::class);
    }

    public function test_the_cache_is_cleared_after_the_commit_and_not_on_rollback(): void
    {
        $this->lookUp();

        DB::beginTransaction();
        $this->plan->update(['name' => 'Renamed']);
        $this->assertSame(0, $this->queriesDuring(fn () => $this->lookUp()), 'Cleared before the commit.');
        DB::commit();
        $this->assertGreaterThan(0, $this->queriesDuring(fn () => $this->lookUp()));

        DB::beginTransaction();
        $this->plan->update(['name' => 'Never saved']);
        DB::rollBack();
        $this->assertSame(0, $this->queriesDuring(fn () => $this->lookUp()));
        $this->assertSame('Renamed', $this->catalog->current($this->plan->id)->planName);
    }

    public function test_a_write_that_bypasses_the_models_is_corrected_by_the_ttl(): void
    {
        $this->lookUp();
        DB::table('plan_versions')->update(['included_units' => 7]);

        $this->travel(59)->minutes();
        $this->assertSame(3000, $this->catalog->current($this->plan->id)->includedUnits);

        $this->travel(2)->minutes();
        $this->assertSame(7, $this->catalog->current($this->plan->id)->includedUnits);
        $this->assertSame(3000, $this->catalog->version($this->versionId)->includedUnits);

        $this->travel(24)->hours();
        $this->assertSame(7, $this->catalog->version($this->versionId)->includedUnits);
    }

    public function test_an_unchanged_price_does_not_create_a_version(): void
    {
        $this->catalog->update($this->plan, 'Renamed', ['base_price_minor' => 300_000]);

        $this->assertSame(1, PlanVersion::count());
    }

    private function lookUp(): void
    {
        $this->catalog->current($this->plan->id);
        $this->catalog->version($this->versionId);
    }
}
