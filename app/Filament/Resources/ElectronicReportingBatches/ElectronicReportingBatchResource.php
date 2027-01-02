<?php

namespace App\Filament\Resources\ElectronicReportingBatches;

use App\Filament\Concerns\UsesOrganizationPresentation;
use App\Filament\Resources\ElectronicReportingBatches\Pages\ListElectronicReportingBatches;
use App\Models\ElectronicReportingBatch;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ElectronicReportingBatchResource extends Resource
{
    use UsesOrganizationPresentation;

    protected static ?string $model = ElectronicReportingBatch::class;

    protected static string $organizationModule = 'invoicing';

    protected static ?string $presentationGroupKey = 'commercial_activity';

    protected static ?string $presentationKey = 'invoicing';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $pluralModelLabel = 'suivi des transmissions';

    protected static ?int $navigationSort = 73;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('end_period', 'desc')->columns([
            TextColumn::make('kind')->label('Nature')->badge(),
            TextColumn::make('role_code')->label('Rôle')->badge(),
            TextColumn::make('start_period')->label('Début')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('end_period')->label('Fin')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('events')->label('Retours conservés')
                ->formatStateUsing(fn (?array $state): string => collect($state ?? [])
                    ->map(fn (mixed $event): string => is_array($event)
                        ? implode(' · ', array_filter([
                            is_scalar($event['id'] ?? null) ? '#'.$event['id'] : null,
                            is_scalar($event['status_code'] ?? null) ? (string) $event['status_code'] : 'Statut non précisé',
                            is_scalar($event['created_at'] ?? null) ? (string) $event['created_at'] : null,
                        ]))
                        : 'Retour non reconnu')
                    ->implode(' | ') ?: 'Aucun retour')
                ->wrap(),
            TextColumn::make('synchronized_at')->label('Relevé le')->dateTime('d/m/Y H:i')->placeholder('—'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListElectronicReportingBatches::route('/')];
    }
}
