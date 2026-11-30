<?php

namespace App\Filament\Resources\Subscriptions;

use App\Exceptions\ApiError;
use App\Models\Media;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Services\Subscriptions\Subscriptions;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** "Record payment" action shared by the subscription list, page and request inbox. */
class PaymentForm
{
    /**
     * @param  callable(mixed, bool): Subscription  $resolveSubscription  Called with $persist = false to
     *                                                                    build the form (may return an unsaved subscription) and with true, inside the payment
     *                                                                    transaction, to get the subscription to pay.
     */
    public static function action(string $name, callable $resolveSubscription): Action
    {
        return Action::make($name)
            ->label(__('Record payment'))
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->authorize(fn () => auth()->user()->can('payments.record'))
            ->schema(fn ($record) => self::schema($resolveSubscription($record, false)))
            ->fillForm(fn ($record) => [
                'periods' => 1,
                'amount' => $resolveSubscription($record, false)->plan->price,
                'method' => 'cash',
                'paid_on' => app(Subscriptions::class)->today()->toDateString(),
                'idempotency_key' => (string) Str::uuid(),
                // The plan this form was opened for: confirming is refused if it changed meanwhile.
                'quoted_plan_id' => $resolveSubscription($record, false)->plan_id,
            ])
            ->modalSubmitActionLabel(__('Record'))
            ->action(function (array $data, $record, Action $action) use ($resolveSubscription) {
                try {
                    // The subscription (if new) and the payment are saved together, after staff confirm.
                    $payment = DB::transaction(function () use ($data, $record, $resolveSubscription) {
                        if ($record instanceof SubscriptionRequest) {
                            // Two people handling the same request: only the first records a payment.
                            // The request is locked before the subscription, the same order as the payment service.
                            $record = SubscriptionRequest::query()->lockForUpdate()->findOrFail($record->id);
                            if ($record->status !== 'open') {
                                throw new \DomainException(__('This request was already handled.'));
                            }
                            if ($record->plan_id !== (int) $data['quoted_plan_id']) {
                                throw new \DomainException(__('The student changed the plan since you opened this form. Close it and open it again.'));
                            }
                        }

                        return app(Subscriptions::class)->recordPayment($resolveSubscription($record, true), [
                            'expected_plan_id' => (int) $data['quoted_plan_id'],
                            'amount' => (int) $data['amount'],
                            'method' => $data['method'],
                            'reference' => $data['reference'] ?? null,
                            'periods' => (int) $data['periods'],
                            'paid_on' => $data['paid_on'] ?? null,
                            'receipt_media_id' => self::storeReceipt($data['receipt'] ?? null),
                            'idempotency_key' => $data['idempotency_key'] ?? null,
                        ], auth()->user());
                    });
                } catch (\DomainException|ApiError $e) {
                    Notification::make()->warning()->title($e->getMessage())->send();
                    $action->halt();

                    return;
                }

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
            DatePicker::make('paid_on')->label(__('Payment date'))
                ->helperText(__('The day the student paid, if it was before today.'))
                ->native(false)->displayFormat('d/m/Y')->required()->live()
                ->maxDate(app(Subscriptions::class)->today())
                ->minDate(app(Subscriptions::class)->today()->subDays(Subscriptions::MAX_BACKDATE_DAYS)),
            // What the student gets, before staff confirm.
            Placeholder::make('access')->label(__('Access'))
                ->content(function (Get $get) use ($subscription) {
                    $paidOn = rescue(fn () => CarbonImmutable::parse((string) $get('paid_on')), null, report: false);
                    ['start' => $start, 'end' => $end] = app(Subscriptions::class)->periodFor($subscription, (int) $get('periods'), $paidOn);

                    return __('From :start to :end', ['start' => $start->isoFormat('LL'), 'end' => $end->isoFormat('LL')]);
                }),
            Select::make('method')->label(__('Method'))->options(collect(Payment::METHODS)->mapWithKeys(fn ($m) => [$m => __("payment_method.{$m}")]))->required(),
            TextInput::make('reference')->label(__('Receipt or transfer number'))->maxLength(100),
            FileUpload::make('receipt')->label(__('Receipt (photo or PDF)'))
                ->disk('media')->directory('receipts/'.now()->format('Y/m'))->visibility('private')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])->maxSize(8192),
            // Same key for the whole modal: a double click records one payment.
            Hidden::make('idempotency_key'),
            Hidden::make('quoted_plan_id'),
        ];
    }

    protected static function storeReceipt(?string $path): ?int
    {
        if (! $path) {
            return null;
        }

        return Media::query()->create([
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
