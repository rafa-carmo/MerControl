<?php

use App\Models\FinancialLaunch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('credit card installments are spread across their billing months', function () {
    $this->actingAs(User::factory()->create());

    $flow = DB::table('financial_flows')->insertGetId(['year' => 2027]);
    $launch = DB::table('financial_launches')->insertGetId([
        'financial_flow_id' => $flow,
        'month' => '2027-01-01',
    ]);
    $type = DB::table('expense_types')->insertGetId(['name' => 'Utilities']);
    $credit = DB::table('payment_methods')->insertGetId(['name' => 'Cartão de Crédito']);
    $revenueType = DB::table('revenue_types')->insertGetId(['name' => 'Salário']);
    DB::table('revenues')->insert([
        'financial_launch_id' => $launch,
        'revenue_type_id' => $revenueType,
        'value' => 5300,
    ]);
    $card = DB::table('credit_cards')->insertGetId([
        'name' => 'Santander',
        'expiration_date' => '2027-01-07',
        'invoice_closing_date' => '2027-01-13',
    ]);

    $this->post(route('expenses.store', [
        'financial_flow' => $flow,
        'financial_launch' => $launch,
    ]), [
        'expenseType' => $type,
        'value' => 1000,
        'description' => 'Alura',
        'paymentMethod' => $credit,
        'date_expense' => '2027-01-06',
        'credit_card_id' => $card,
        'installments_quantity' => 5,
    ])->assertRedirect();

    expect(DB::table('payment_installments')->orderBy('installment_number')->pluck('installment_value')->map(fn ($value) => (float) $value)->all())
        ->toBe([200.0, 200.0, 200.0, 200.0, 200.0]);
    expect(DB::table('credit_card_bills')->orderBy('reference_date')->pluck('reference_date')->all())
        ->toBe(['2027-01-07', '2027-02-07', '2027-03-07', '2027-04-07', '2027-05-07']);
    expect((float) FinancialLaunch::findOrFail($launch)->net_worth)->toBe(5100.0);
});

test('expense list includes card closing date and purchase date details', function () {
    $this->actingAs(User::factory()->create());

    $flow = DB::table('financial_flows')->insertGetId(['year' => 2027]);
    $launch = DB::table('financial_launches')->insertGetId([
        'financial_flow_id' => $flow,
        'month' => '2027-01-01',
    ]);
    $type = DB::table('expense_types')->insertGetId(['name' => 'Food']);
    $credit = DB::table('payment_methods')->insertGetId(['name' => 'Cartão de Crédito']);
    $card = DB::table('credit_cards')->insertGetId([
        'name' => 'Santander',
        'expiration_date' => '2027-01-07',
        'invoice_closing_date' => '2027-01-13',
    ]);
    $expense = DB::table('expenses')->insertGetId([
        'financial_launch_id' => $launch,
        'expense_type_id' => $type,
        'payment_method_id' => $credit,
        'date_expense' => '2027-01-06',
        'value' => 50,
    ]);
    $bill = DB::table('credit_card_bills')->insertGetId([
        'credit_card_id' => $card,
        'reference_date' => '2027-01-07',
    ]);
    DB::table('payment_installments')->insert([
        'expense_id' => $expense,
        'installment_number' => 1,
        'installment_value' => 50,
        'credit_card_bill_id' => $bill,
    ]);

    $this->get(route('expenses.index', [
        'financial_flow' => $flow,
        'financial_launch' => $launch,
    ]))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
        ->component('Expenses/Index')
        ->where('expenses.data.0.date_expense', '2027-01-06')
        ->where('expenses.data.0.payment_installments.0.credit_card_bill.credit_card.invoice_closing_date', '2027-01-13')
        ->has('expenses.data.0.payment_installments', 1));
});
