<?php

namespace App\Filament\Pages;

use App\Filament\NavGroup;
use App\Services\Settings\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Mail;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Administration;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'settings';

    /** @var array<string, array<string, mixed>> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public function getTitle(): string
    {
        return __('Settings');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $values = [];
        foreach (app(Settings::class)->all() as $key => $value) {
            [$group, $field] = explode('.', $key, 2);
            $values[$group][$field] = $value;
        }

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $locales = collect(config('taalim.locales'))->map(fn ($l) => $l['name'])->all();

        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('settings')
                    ->persistTabInQueryString()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make(__('School'))
                            ->icon(Heroicon::OutlinedAcademicCap)
                            ->columns(2)
                            ->schema([
                                TextInput::make('site.name')->label(__('School name'))->required()->maxLength(100),
                                TextInput::make('site.tagline')->label(__('Tagline'))->maxLength(160),
                                TextInput::make('site.support_email')->label(__('Support email'))->email(),
                                TextInput::make('site.support_phone')->label(__('Support phone'))->tel()->maxLength(30),
                                Select::make('site.default_locale')->label(__('Default language'))->options($locales)->required(),
                                CheckboxList::make('site.locales')->label(__('Languages offered'))
                                    ->options($locales)->columns(3)->required()->minItems(1),
                                Toggle::make('registration.open')->label(__('Students can create their own account'))
                                    ->helperText(__('When off, only staff can create accounts.')),
                            ]),
                        Tab::make(__('Subscriptions'))
                            ->icon(Heroicon::OutlinedCreditCard)
                            ->schema([
                                TagsInput::make('subscriptions.reminder_days')->label(__('Remind students this many days before expiry'))
                                    ->nestedRecursiveRules(['integer', 'min:0', 'max:60']),
                                Textarea::make('subscriptions.payment_instructions')->label(__('How to pay'))
                                    ->helperText(__('Shown on the plans page and in the app: office address and opening hours, transfer details (CCP or bank account), what to bring.'))
                                    ->rows(5)->maxLength(2000),
                            ]),
                        Tab::make(__('Live classes'))
                            ->icon(Heroicon::OutlinedVideoCamera)
                            ->columns(2)
                            ->schema([
                                TextInput::make('live.join_open_minutes_before')->label(__('Join button opens (minutes before start)'))
                                    ->integer()->minValue(0)->maxValue(120)->required(),
                                TagsInput::make('live.reminder_minutes_before')->label(__('Reminders (minutes before start)'))
                                    ->nestedRecursiveRules(['integer', 'min:5', 'max:10080']),
                            ]),
                        Tab::make(__('Security'))
                            ->icon(Heroicon::OutlinedShieldCheck)
                            ->columns(2)
                            ->schema([
                                Toggle::make('security.one_sign_in')->label(__('Students can be signed in on one device at a time'))
                                    ->helperText(__('Signing in on another device signs the first one out. Teachers and office staff are not limited.')),
                                TextInput::make('security.new_devices_per_30_days')->label(__('New devices allowed per 30 days'))
                                    ->helperText(__('After that, the office resets the limit from the user\'s page. 0 means no limit.'))
                                    ->integer()->minValue(0)->maxValue(20)->required(),
                                TextInput::make('security.lessons_per_hour')->label(__('Different lessons a student can open per hour'))
                                    ->helperText(__('Stops a script from copying a whole course. 0 means no limit.'))
                                    ->integer()->minValue(0)->maxValue(1000)->required(),
                                TextInput::make('security.videos_per_hour')->label(__('Different videos per hour'))
                                    ->integer()->minValue(0)->maxValue(1000)->required(),
                                TextInput::make('security.files_per_day')->label(__('PDFs and files per day'))
                                    ->integer()->minValue(0)->maxValue(1000)->required(),
                                TextInput::make('security.flag_networks_per_day')->label(__('Flag an account used from this many networks in a day'))
                                    ->helperText(__('One account used by a group shows up from many places.'))
                                    ->integer()->minValue(2)->maxValue(100)->required(),
                                Toggle::make('security.freeze_on_flag')->label(__('Pause access to lessons when an account is flagged'))
                                    ->helperText(__('Until the office reviews it under Accounts to check. Payments and messages keep working.')),
                            ]),
                        Tab::make(__('Email'))
                            ->icon(Heroicon::OutlinedEnvelope)
                            ->schema([
                                Actions::make([$this->testEmailAction()]),
                            ]),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('Save'))->submit('save')->keyBindings(['mod+s']),
                    ])->sticky(),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $known = array_keys(config('taalim.settings'));
        $values = [];

        foreach ($state as $group => $fields) {
            foreach ((array) $fields as $field => $value) {
                $key = "{$group}.{$field}";
                if (in_array($key, $known, true)) {
                    $values[$key] = $value;
                }
            }
        }

        foreach (['subscriptions.reminder_days', 'live.reminder_minutes_before'] as $key) {
            if (isset($values[$key])) {
                $values[$key] = collect($values[$key])->map(fn ($v) => (int) $v)->unique()->sortDesc()->values()->all();
            }
        }
        $values['live.join_open_minutes_before'] = (int) ($values['live.join_open_minutes_before'] ?? 15);
        $values['security.new_devices_per_30_days'] = (int) ($values['security.new_devices_per_30_days'] ?? 2);
        $values['security.one_sign_in'] = (bool) ($values['security.one_sign_in'] ?? true);
        $values['security.freeze_on_flag'] = (bool) ($values['security.freeze_on_flag'] ?? false);
        foreach (['security.lessons_per_hour' => 60, 'security.videos_per_hour' => 30, 'security.files_per_day' => 30, 'security.flag_networks_per_day' => 10] as $key => $default) {
            $values[$key] = (int) ($values[$key] ?? $default);
        }

        if (! in_array($values['site.default_locale'] ?? null, $values['site.locales'] ?? [], true)) {
            $values['site.locales'][] = $values['site.default_locale'];
        }

        app(Settings::class)->set($values);

        activity()->causedBy(auth()->user())
            ->withProperties(['keys' => array_keys($values)])
            ->log('settings.updated');

        Notification::make()->success()->title(__('Settings saved'))->send();
    }

    protected function testEmailAction(): Action
    {
        return Action::make('testEmail')
            ->label(__('Send a test email'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->schema([
                TextInput::make('to')->label(__('Send to'))->email()->required()->default(fn () => auth()->user()->email),
            ])
            ->action(function (array $data) {
                try {
                    Mail::raw(__('This is a test email from :site. If you can read it, email sending works.', ['site' => setting('site.name')]),
                        fn ($m) => $m->to($data['to'])->subject(__('Test email')));

                    Notification::make()->success()->title(__('Test email sent to :to', ['to' => $data['to']]))->send();
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title(__('Email failed'))->body($e->getMessage())->persistent()->send();
                }
            });
    }
}
