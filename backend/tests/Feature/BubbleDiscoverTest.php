<?php

namespace Tests\Feature;

use App\Models\Bubble;
use App\Models\BubbleSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BubbleDiscoverTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->me = User::factory()->create();
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($u);
    }

    private function bubble(string $name, array $attrs = []): string
    {
        $id = $this->as($this->admin)->postJson('/api/admin/bubbles', [
            'name' => $name, 'pot_amount' => 20_000, 'max_positions' => 4, 'period_unit' => 'days', 'period_value' => 7,
        ])->assertCreated()->json('id');
        if ($attrs) {
            Bubble::query()->whereKey($id)->update($attrs);
        }

        return $id;
    }

    private function slot(string $bubble, User $user, ?string $createdAt = null): void
    {
        $n = BubbleSlot::query()->where('bubble_id', $bubble)->count() + 1;
        (new BubbleSlot)->forceFill(['bubble_id' => $bubble, 'user_id' => $user->id, 'slot_number' => $n, 'created_at' => $createdAt ?? now()])->save();
    }

    public function test_new_and_trending_lists_only_show_open_bubbles(): void
    {
        $fresh = $this->bubble('Fraîche');
        $old = $this->bubble('Ancienne', ['created_at' => now()->subDays(40)]);
        $hot = $this->bubble('Populaire', ['created_at' => now()->subDays(30)]);
        $cancelled = $this->bubble('Annulée', ['status' => Bubble::CANCELLED]);
        $started = $this->bubble('Démarrée', ['status' => Bubble::ACTIVE]);

        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->slot($hot, $a);
        $this->slot($hot, $b);
        $this->slot($old, $a, now()->subDays(20));  // adhésion trop ancienne : ne fait pas « cartonner »
        $this->slot($started, $a);                   // bulle démarrée : jamais proposée

        $res = $this->as($this->me)->getJson('/api/bubbles/discover')->assertOk();

        $this->assertSame([$fresh], collect($res->json('new'))->pluck('id')->all());
        $this->assertSame([$hot], collect($res->json('trending'))->pluck('id')->all());
        $this->assertSame(2, $res->json('trending.0.recent_joins'));
        $this->assertSame(2, $res->json('trending.0.free_positions'));
        $this->assertTrue($res->json('trending.0.can_join'));

        // L'ancienne bulle ouverte et calme reste rejoignable, dans « open » ; jamais l'annulée ni la démarrée
        $this->assertSame([$old], collect($res->json('open'))->pluck('id')->all());
        $ids = collect($res->json('new'))->merge($res->json('trending'))->merge($res->json('open'))->pluck('id');
        $this->assertFalse($ids->contains($cancelled) || $ids->contains($started));
    }

    public function test_no_member_data_is_exposed_and_my_positions_are_counted(): void
    {
        $id = $this->bubble('Ouverte');
        $other = User::factory()->create(['full_name' => 'Secret Personne']);
        $this->slot($id, $other);
        $this->slot($id, $this->me);

        $res = $this->as($this->me)->getJson('/api/bubbles/discover')->assertOk();

        $this->assertSame(1, $res->json('new.0.my_positions'));
        $json = $res->getContent();
        $this->assertStringNotContainsString('Secret Personne', $json);
        $this->assertStringNotContainsString($other->phone, $json);
        $this->assertStringNotContainsString('members', $json);
    }

    public function test_can_join_is_false_when_my_limit_is_reached_and_route_needs_login(): void
    {
        $id = $this->bubble('Limitée', ['max_positions_per_member' => 1]);
        $this->slot($id, $this->me);

        $this->as($this->me)->getJson('/api/bubbles/discover')->assertOk()->assertJsonPath('new.0.can_join', false);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/bubbles/discover')->assertUnauthorized();
    }
}
