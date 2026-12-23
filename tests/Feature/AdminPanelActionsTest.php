<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\AiRunResource;
use App\Filament\Resources\ReferralConversionResource\Pages\ListReferralConversions;
use App\Filament\Resources\SupportTicketResource\Pages\ListSupportTickets;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\WebhookDeliveryResource;
use App\Models\AiRun;
use App\Models\ReferralConversion;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\TotpService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminPanelActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
        $totp = app(TotpService::class);
        $totp->confirmEnrollment($this->admin, (new Google2FA)->getCurrentOtp($totp->beginEnrollment($this->admin)['secret']));
        $this->actingAs($this->admin->fresh());

        // Livewire's test requests carry no session, unlike real ones.
        $this->app->rebinding('request', fn ($app, Request $request) => $request->setLaravelSession($app['session.store']));
    }

    private function confirmIdentity(): void
    {
        session()->put('sudo_at', now()->toIso8601String());
    }

    public function test_account_changes_ask_for_identity_first(): void
    {
        $user = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->mountAction(TestAction::make('suspend')->table($user))
            ->assertRedirect('/sudo');

        $this->assertSame('active', $user->fresh()->status);
        $this->assertStringEndsWith('/admin/users', session('url.intended'));
    }

    public function test_identity_that_expires_while_the_dialog_is_open_stops_the_change(): void
    {
        $user = User::factory()->create();
        $this->confirmIdentity();
        $page = Livewire::test(ListUsers::class)
            ->mountAction(TestAction::make('suspend')->table($user))
            ->setActionData(['reason' => 'Abuse report']);

        $this->travel(11)->minutes();
        $page->callMountedAction()->assertRedirect('/sudo');

        $this->assertSame('active', $user->fresh()->status);
    }

    public function test_account_changes_need_a_reason_and_are_audited(): void
    {
        $user = User::factory()->create();
        $revision = (int) $user->auth_revision;
        $this->confirmIdentity();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('suspend')->table($user), ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame('active', $user->fresh()->status);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('suspend')->table($user), ['reason' => 'Abuse report'])
            ->assertHasNoActionErrors();
        $this->assertSame('suspended', $user->fresh()->status);
        $this->assertGreaterThan($revision, $user->fresh()->auth_revision);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'admin.user.suspend',
            'actor_id' => $this->admin->id,
            'subject_id' => (string) $user->id,
            'reason' => 'Abuse report',
        ]);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('unsuspend')->table($user), ['reason' => 'Appeal'])
            ->callAction(TestAction::make('change_role')->table($user), ['role' => 'admin', 'reason' => 'Joined the team']);
        $this->assertSame('active', $user->fresh()->status);
        $this->assertSame('admin', $user->fresh()->role);
    }

    public function test_admins_cannot_suspend_or_demote_themselves(): void
    {
        $this->confirmIdentity();

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('suspend')->table($this->admin))
            ->assertActionHidden(TestAction::make('change_role')->table($this->admin));
    }

    public function test_ticket_edits_go_through_the_ticket_service(): void
    {
        $ticket = SupportTicket::query()->create([
            'user_id' => User::factory()->create()->id, 'subject' => 'Help', 'status' => 'open', 'priority' => 'normal',
        ]);

        Livewire::test(ListSupportTickets::class)
            ->callAction(TestAction::make('edit')->table($ticket), ['status' => 'closed', 'priority' => 'high'])
            ->assertHasNoActionErrors();

        $this->assertSame('closed', $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->closed_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'support.ticket.updated', 'subject_id' => (string) $ticket->id]);
    }

    public function test_rewarding_a_referral_records_the_payout(): void
    {
        $conversion = ReferralConversion::query()->create([
            'referrer_id' => User::factory()->create()->id,
            'referred_user_id' => User::factory()->create()->id,
            'source' => 'code',
            'status' => 'signed_up',
        ]);
        $this->confirmIdentity();

        Livewire::test(ListReferralConversions::class)
            ->sortTable('created_at')
            ->assertActionHidden(TestAction::make('reward')->table($conversion))
            ->callAction(TestAction::make('approve')->table($conversion), ['reason' => 'Looks real'])
            ->callAction(TestAction::make('reward')->table($conversion), ['amount' => 12.5, 'reason' => 'Reward'])
            ->assertHasNoActionErrors();

        $this->assertSame('rewarded', $conversion->fresh()->status);
        $this->assertDatabaseHas('referral_reward_ledger', ['conversion_id' => $conversion->id, 'amount_cents' => 1250]);
    }

    public function test_records_written_by_the_system_are_read_only(): void
    {
        $this->assertFalse(AiRunResource::canEdit(new AiRun) || AiRunResource::canDelete(new AiRun));
        $this->assertFalse(WebhookDeliveryResource::canEdit(new WebhookDelivery) || WebhookDeliveryResource::canDelete(new WebhookDelivery));
        $this->assertFalse(UserResource::canEdit($this->admin) || UserResource::canDelete($this->admin));
    }
}
