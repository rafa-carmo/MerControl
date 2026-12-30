<?php

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('creating a financial launch in February stores February even when today is the 29th', function () {
    $this->actingAs(User::factory()->create());

    $flow = DB::table('financial_flows')->insertGetId(['year' => 2027]);

    Carbon::setTestNow('2026-12-29 12:00:00');

    try {
        $this->post(route('financial-launches.store', ['financial_flow' => $flow]), [
            'month' => '2027-02',
        ])->assertRedirect();

        expect(DB::table('financial_launches')->value('month'))->toBe('2027-02-01');
    } finally {
        Carbon::setTestNow();
    }
});
