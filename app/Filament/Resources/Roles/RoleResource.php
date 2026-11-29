<?php

namespace App\Filament\Resources\Roles;

use App\Enums\NavigationGroupEnum;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Filament\Resources\Roles\Tables\RolesTable;
use BackedEnum;
use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use BezhanSalleh\FilamentShield\Traits\HasShieldFormComponents;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Livewire\Component as Livewire;
use Spatie\Permission\Models\Role;
use UnitEnum;

class RoleResource extends Resource implements HasShieldPermissions
{
    use HasShieldFormComponents {
        getSelectAllFormComponent as shieldSelectAllFormComponent;
    }

    protected static ?string $model = Role::class;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroupEnum::SETTINGS;

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    public static function getPermissionPrefixes(): array
    {
        return [
            'view',
            'view_any',
            'create',
            'update',
            'delete',
            'delete_any',
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return RoleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RolesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}/view'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    public static function getCluster(): ?string
    {
        return Utils::getResourceCluster() ?? static::$cluster;
    }

    public static function getModel(): string
    {
        return Utils::getRoleModel();
    }

    public static function getModelLabel(): string
    {
        return __('filament-shield::filament-shield.resource.label.role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-shield::filament-shield.resource.label.roles');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-shield::filament-shield.nav.role.label');
    }

    public static function getNavigationIcon(): string
    {
        return __('filament-shield::filament-shield.nav.role.icon');
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return Utils::getResourceSlug();
    }

    /**
     * Shield's "select all" switch, with a live count under it so a partly selected role is visible before saving.
     */
    public static function getSelectAllFormComponent(): Component
    {
        return static::shieldSelectAllFormComponent()
            ->helperText(function (Livewire $livewire): HtmlString {
                [$selected, $total] = static::permissionSelectionCounts($livewire);

                $count = __(':selected of :total permissions selected', ['selected' => $selected, 'total' => $total]);
                $note = $selected > 0 && $selected < $total
                    ? ' — '.__('Some permissions are left out, so "select all" is off.')
                    : '';

                return new HtmlString('<strong>'.e($count).'</strong>'.e($note));
            });
    }

    /**
     * @return array{0: int, 1: int}
     */
    public static function permissionSelectionCounts(Livewire $livewire): array
    {
        /** @var array<string, mixed> $data */
        $data = $livewire->data ?? [];

        $selected = collect($data)
            ->except(['name', 'guard_name', 'select_all', Utils::getTenantModelForeignKey()])
            ->filter(fn (mixed $value): bool => is_array($value))
            ->flatten()
            ->unique()
            ->count();

        $total = once(fn (): int => (Utils::isResourceTabEnabled() ? (int) static::getResourceTabBadgeCount() : 0)
            + (Utils::isPageTabEnabled() ? count(static::getPageOptions()) : 0)
            + (Utils::isWidgetTabEnabled() ? count(static::getWidgetOptions()) : 0)
            + (Utils::isCustomPermissionTabEnabled() ? count(FilamentShield::getCustomPermissions()) : 0));

        return [$selected, $total];
    }
}
