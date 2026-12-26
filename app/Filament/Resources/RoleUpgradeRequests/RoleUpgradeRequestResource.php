<?php

namespace App\Filament\Resources\RoleUpgradeRequests;

use App\Filament\Pages\Messages;
use App\Filament\Resources\RoleUpgradeRequests\Pages\ListRoleUpgradeRequests;
use App\Models\DeliveryCompany;
use App\Models\DeliveryProfile;
use App\Models\RoleUpgradeRequest;
use App\Models\VendorProfile;
use App\Services\ChatService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class RoleUpgradeRequestResource extends Resource
{
    protected static ?string $model = RoleUpgradeRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationLabel = 'طلبات ترقية الحسابات';

    protected static ?string $modelLabel = 'طلب ترقية';

    protected static ?string $pluralModelLabel = 'طلبات ترقية الحسابات';

    protected static string|\UnitEnum|null $navigationGroup = 'المستخدمون';

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('المستخدم')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('user.phone')
                    ->label('الجوال')
                    ->placeholder('—'),

                TextColumn::make('requested_role')
                    ->label('الصلاحية المطلوبة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => RoleUpgradeRequest::roleLabels()[$state] ?? $state)
                    ->color('info'),

                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => RoleUpgradeRequest::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        RoleUpgradeRequest::STATUS_APPROVED => 'success',
                        RoleUpgradeRequest::STATUS_REJECTED => 'danger',
                        RoleUpgradeRequest::STATUS_UNDER_REVIEW => 'info',
                        default => 'warning',
                    }),

                TextColumn::make('payload.notes')
                    ->label('ملاحظات صاحب الطلب')
                    ->placeholder('—')
                    ->limit(60)
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('تاريخ الطلب')
                    ->since(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('document')
                    ->label('تنزيل مستند الهوية')
                    ->icon('heroicon-o-document-arrow-down')
                    ->visible(fn (RoleUpgradeRequest $record) => filled($record->identity_document))
                    ->url(fn (RoleUpgradeRequest $record) => route('admin.role-requests.document', $record))
                    ->openUrlInNewTab(),
                Action::make('callApplicant')->label('اتصال للتحقق')->icon('heroicon-o-phone')
                    ->url(fn (RoleUpgradeRequest $record) => 'tel:'.preg_replace('/[^0-9+]/', '', (string) $record->user?->phone))
                    ->visible(fn (RoleUpgradeRequest $record) => filled($record->user?->phone)),
                Action::make('approve')
                    ->schema(fn (RoleUpgradeRequest $record) => $record->requested_role === RoleUpgradeRequest::ROLE_DELIVERY
                        ? [Checkbox::make('verified')->label('تواصلت مع المندوب وتحققت من رقم الجوال')->accepted()] : [])
                    ->modalDescription(fn (RoleUpgradeRequest $record) => $record->requested_role === RoleUpgradeRequest::ROLE_DELIVERY ? 'تأكد من التواصل مع المندوب والتحقق من رقم جواله قبل الاعتماد: '.$record->user->phone : 'تأكيد اعتماد الطلب')
                    ->label('موافقة وتفعيل')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (RoleUpgradeRequest $record) => in_array($record->status, [RoleUpgradeRequest::STATUS_PENDING, RoleUpgradeRequest::STATUS_UNDER_REVIEW], true))
                    ->action(function (RoleUpgradeRequest $record): void {
                        DB::transaction(function () use ($record): void {
                            $user = $record->user;
                            if ($record->requested_role === RoleUpgradeRequest::ROLE_DELIVERY && blank($user->phone)) {
                                throw ValidationException::withMessages(['verified' => 'يجب إضافة رقم الجوال قبل الاعتماد.']);
                            }
                            $payload = $record->payload ?? [];

                            Role::firstOrCreate(['name' => $record->requested_role, 'guard_name' => 'web']);
                            $user->assignRole($record->requested_role);

                            if ($record->requested_role === RoleUpgradeRequest::ROLE_VENDOR) {
                                VendorProfile::updateOrCreate(
                                    ['user_id' => $user->id],
                                    [
                                        'store_name' => $payload['store_name'] ?: ($user->name.' متجر'),
                                        'store_type' => $payload['store_type'] ?: 'general',
                                        'phone' => $user->phone,
                                        'address' => $payload['address'] ?? $user->address,
                                        'zone_id' => $payload['zone_id'] ?? null,
                                        'area_id' => $payload['area_id'] ?? null,
                                        'is_active' => true,
                                        'is_approved' => true,
                                    ]
                                );
                            } elseif ($record->requested_role === RoleUpgradeRequest::ROLE_DELIVERY_MANAGER) {
                                $company = $user->managedCompany ?? DeliveryCompany::create([
                                    'name' => $payload['company_name'] ?: ('شركة '.$user->name),
                                    'phone' => $user->phone,
                                    'address' => $payload['address'] ?? $user->address,
                                    'zone_id' => $payload['zone_id'] ?? null,
                                    'manager_id' => $user->id,
                                    'is_active' => true,
                                ]);
                                $company->update(['is_active' => true]);

                                DeliveryProfile::updateOrCreate(
                                    ['user_id' => $user->id],
                                    [
                                        'company_id' => $company->id,
                                        'type' => DeliveryProfile::TYPE_MANAGER,
                                        'zone_id' => $payload['zone_id'] ?? null,
                                        'address' => $payload['address'] ?? $user->address,
                                        'is_active' => true,
                                    ]
                                );
                            } elseif ($record->requested_role === RoleUpgradeRequest::ROLE_DELIVERY) {
                                DeliveryProfile::updateOrCreate(
                                    ['user_id' => $user->id],
                                    [
                                        'company_id' => $payload['company_id'] ?? null,
                                        'type' => DeliveryProfile::TYPE_DRIVER,
                                        'phone_verified' => filled($user->phone),
                                        'zone_id' => $payload['zone_id'] ?? null,
                                        'address' => $payload['address'] ?? $user->address,
                                        'is_active' => true,
                                    ]
                                );
                            }

                            $record->update([
                                'status' => RoleUpgradeRequest::STATUS_APPROVED,
                                'reviewed_by' => auth()->id(),
                                'reviewed_at' => now(),
                            ]);
                        });

                        Notification::make()->title('تمت الموافقة على ترقية الحساب وتفعيله.')->success()->send();
                    }),

                Action::make('reject')
                    ->label('رفض')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('admin_notes')
                            ->label('سبب الرفض')
                            ->required(),
                    ])
                    ->visible(fn (RoleUpgradeRequest $record) => in_array($record->status, [RoleUpgradeRequest::STATUS_PENDING, RoleUpgradeRequest::STATUS_UNDER_REVIEW], true))
                    ->action(function (RoleUpgradeRequest $record, array $data): void {
                        $record->update([
                            'status' => RoleUpgradeRequest::STATUS_REJECTED,
                            'admin_notes' => $data['admin_notes'],
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                        ]);

                        Notification::make()->title('تم رفض الطلب.')->warning()->send();
                    }),

                Action::make('chat')
                    ->label('مراسلة للتحقق')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('info')
                    ->action(function (RoleUpgradeRequest $record): void {
                        $conv = app(ChatService::class)->openAdminSupport($record->user, auth()->user());
                        $conv->update(['role_upgrade_request_id' => $record->id]);
                        if ($record->status === RoleUpgradeRequest::STATUS_PENDING) {
                            $record->update(['status' => RoleUpgradeRequest::STATUS_UNDER_REVIEW]);
                        }
                    })
                    ->url(fn () => Messages::getUrl()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoleUpgradeRequests::route('/'),
        ];
    }
}
