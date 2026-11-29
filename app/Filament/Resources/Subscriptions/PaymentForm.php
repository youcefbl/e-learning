<?php

namespace App\Filament\Resources\Subscriptions;

use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Subscriptions\Subscriptions;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/** "Record payment" action shared by the subscription list, page and request inbox. */
class PaymentForm
{
    /** @param  callable(mixed): Subscription  $resolveSubscription */
    public static function action(string $name, callable $resolveSubscription): Action
    {
        return Action::make($name)
            ->label(__('Record payment'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->authorize(fn () => auth()->user()->can('payments.record'))
            ->schema(fn ($record) => self::schema($resolveSubscription($record)))
            ->fillForm(fn ($record) => [
                'periods' => 1,
                'amount' => $resolveSubscription($record)->plan->price,
                'method' => 'cash',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->modalSubmitActionLabel(__('Record'))
            ->action(function (array $data, $record) use ($resolveSubscription) {
                $subscription = $resolveSubscription($record);
                $payment = app(Subscriptions::class)->recordPayment($subscription, [
                    'amount' => (int) $data['amount'],
                    'method' => $data['method'],
                    'reference' => $data['reference'] ?? null,
                    'periods' => (int) $data['periods'],
                    'receipt_media_id' => self::storeReceipt($data['receipt'] ?? null),
                    'idempotency_key' => $data['idempotency_key'] ?? null,
                ], auth()->user());

                Notification::make()->success()
                    ->title(__('Payment recorded'))
                    ->body(__('Paid until :date.', ['date' => $payment->period_end->isoFormat('LL')]))
                    ->send();
            });
    }

    /** @return array<int, mixed> */
    protected static function schema(Subscription $subscription): array
    {
        $price = $subscription->plan->price;

        return [
            TextInput::make('periods')->label(__('Number of periods'))
                ->helperText(trans_choice(':count month per period|:count months per period', $subscription->plan->duration_months, ['count' => $subscription->plan->duration_months]))
                ->integer()->minValue(1)->maxValue(12)->required()->live()
                ->afterStateUpdated(fn (Set $set, $state) => $set('amount', $price * max(1, (int) $state))),
            TextInput::make('amount')->label(__('Amount received (DA)'))->integer()->minValue(0)->required()->suffix('DA'),
            Select::make('method')->label(__('Method'))->options(collect(Payment::METHODS)->mapWithKeys(fn ($m) => [$m => __("payment_method.{$m}")]))->required(),
            TextInput::make('reference')->label(__('Receipt or transfer number'))->maxLength(100),
            FileUpload::make('receipt')->label(__('Receipt (photo or PDF)'))
                ->disk('media')->directory('receipts/'.now()->format('Y/m'))->visibility('private')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])->maxSize(8192),
            // Same key for the whole modal: a double click records one payment.
            Hidden::make('idempotency_key'),
        ];
    }

    protected static function storeReceipt(?string $path): ?int
    {
        if (! $path) {
            return null;
        }

        return \App\Models\Media::query()->create([
            'uuid' => (string) Str::uuid(),
            'owner_id' => auth()->id(),
            'disk' => 'media',
            'path' => $path,
            'original_name' => basename($path),
            'mime' => str_ends_with($path, '.pdf') ? 'application/pdf' : 'image/jpeg',
            'size' => 0,
            'kind' => 'file',
            'status' => 'ready',
        ])->id;
    }
}
