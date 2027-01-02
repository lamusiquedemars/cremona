<?php

namespace App\Filament\Resources\ElectronicReports;

use App\Filament\Concerns\UsesOrganizationPresentation;
use App\Filament\Resources\ElectronicReports\Pages\ListElectronicReports;
use App\Filament\Resources\ElectronicReports\Pages\ViewElectronicReport;
use App\Models\ElectronicReport;
use App\Services\ElectronicReportingQualificationRecorder;
use App\Services\ElectronicReportingSourceCheck;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ElectronicReportResource extends Resource
{
    use UsesOrganizationPresentation;

    protected static ?string $model = ElectronicReport::class;

    protected static string $organizationModule = 'invoicing';

    protected static ?string $presentationGroupKey = 'commercial_activity';

    protected static ?string $presentationKey = 'invoicing';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'opération e-reporting';

    protected static ?string $pluralModelLabel = 'opérations e-reporting';

    protected static ?int $navigationSort = 72;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Opération préparée')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('invoice.reference')->label('Facture')->placeholder('—'),
                TextEntry::make('kind')->label('Nature')->formatStateUsing(fn (string $state): string => $state === 'payment' ? 'Encaissement' : 'Transaction'),
                TextEntry::make('scope')->label('Périmètre provisoire')->badge()->formatStateUsing(fn (string $state): string => self::scopeLabel($state)),
                TextEntry::make('occurred_on')->label('Date')->date('d/m/Y'),
                TextEntry::make('amount')->label('Montant')->money(fn (ElectronicReport $record): string => $record->currency),
                TextEntry::make('status')->label('État')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                    'pending_review' => 'À contrôler', 'needs_completion' => 'À compléter', 'previewed' => 'Aperçu enregistré', default => $state,
                }),
                TextEntry::make('payload.missing_requirements')->label('Éléments à compléter')->formatStateUsing(fn (?array $state): string => filled($state) ? implode(', ', $state) : '—'),
            ]),
            Section::make('Transmission')->columnSpan(1)->schema([
                TextEntry::make('remote_id')->label('Identifiant Super PDP')->placeholder('Non transmis'),
                TextEntry::make('payload.submission_strategy')->label('Mode de transmission')->formatStateUsing(fn (?string $state): string => match ($state) {
                    'automatic_from_super_pdp_invoice' => 'Alimentation depuis la facture : à confirmer avec Super PDP',
                    'requires_super_pdp_invoice_event' => 'Stratégie de paiement à déterminer selon l’opération',
                    'payment_strategy_unconfirmed' => 'Stratégie de paiement à déterminer selon l’opération',
                    'manual_b2bfr_after_contract_review' => 'Paiement B2B France à qualifier',
                    'manual_b2bint_after_contract_review' => 'Manuel après revue du contrat',
                    default => 'À qualifier',
                }),
                TextEntry::make('submitted_at')->label('Transmise le')->dateTime('d/m/Y H:i')->placeholder('Non transmise'),
                TextEntry::make('acknowledged_at')->label('Accusé le')->dateTime('d/m/Y H:i')->placeholder('Aucun accusé'),
                TextEntry::make('last_error')->label('Erreur')->placeholder('—'),
            ]),
            Section::make('Données conservées')->columnSpanFull()->schema([
                TextEntry::make('qualification_summary')->label('Dernière qualification déclarée')
                    ->state(function (ElectronicReport $record): string {
                        $qualification = $record->qualifications()->first();
                        if ($qualification === null) {
                            return 'Aucune qualification renseignée.';
                        }

                        return implode(' · ', [
                            ElectronicReportingQualificationRecorder::NATURES[$qualification->operation_nature] ?? 'Non reconnu',
                            ElectronicReportingQualificationRecorder::RECIPIENTS[$qualification->recipient_tax_status] ?? 'Non reconnu',
                            ElectronicReportingQualificationRecorder::EXIGIBILITY[$qualification->vat_exigibility] ?? 'Non reconnu',
                            'enregistrée le '.$qualification->created_at->format('d/m/Y à H:i'),
                            'à vérifier fiscalement',
                        ]);
                    }),
                TextEntry::make('qualification_history')->label('Historique des qualifications déclarées')
                    ->state(fn (ElectronicReport $record): array => $record->qualifications()->get()->map(fn ($qualification): string => implode(' · ', [
                        $qualification->created_at->format('d/m/Y à H:i'),
                        'utilisateur #'.$qualification->recorded_by_user_id,
                        ElectronicReportingQualificationRecorder::NATURES[$qualification->operation_nature] ?? 'Non reconnu',
                        ElectronicReportingQualificationRecorder::RECIPIENTS[$qualification->recipient_tax_status] ?? 'Non reconnu',
                        ElectronicReportingQualificationRecorder::EXIGIBILITY[$qualification->vat_exigibility] ?? 'Non reconnu',
                    ]))->all())
                    ->listWithLineBreaks()->placeholder('Aucune qualification renseignée.')->columnSpanFull(),
                TextEntry::make('source_check')->label('Contrôle des données source')
                    ->state(fn (ElectronicReport $record): string => app(ElectronicReportingSourceCheck::class)->message($record)),
                TextEntry::make('payload')->label('Instantané source')->formatStateUsing(fn (array $state): string => json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '—')->fontFamily('mono')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('occurred_on', 'desc')->columns([
            TextColumn::make('invoice.reference')->label('Facture')->searchable()->sortable()->placeholder('—'),
            TextColumn::make('kind')->label('Nature')->formatStateUsing(fn (string $state): string => $state === 'payment' ? 'Encaissement' : 'Transaction'),
            TextColumn::make('scope')->label('Périmètre provisoire')->badge()->formatStateUsing(fn (string $state): string => self::scopeLabel($state)),
            TextColumn::make('amount')->label('Montant')->money(fn (ElectronicReport $record): string => $record->currency),
            TextColumn::make('occurred_on')->label('Date')->date('d/m/Y')->sortable(),
            TextColumn::make('status')->label('État')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                'pending_review' => 'À contrôler', 'needs_completion' => 'À compléter', 'previewed' => 'Aperçu enregistré', default => $state,
            }),
        ])->filters([
            SelectFilter::make('status')->options(['pending_review' => 'À contrôler', 'needs_completion' => 'À compléter', 'previewed' => 'Aperçu enregistré', 'submitted' => 'Transmise', 'acknowledged' => 'Accusée', 'rejected' => 'Rejetée']),
            SelectFilter::make('scope')->options(['b2c' => 'B2C', 'b2b_france' => 'B2B France', 'b2b_international' => 'B2B international']),
        ])->recordActions([ViewAction::make()])
            ->recordUrl(fn (ElectronicReport $record): string => self::getUrl('view', ['record' => $record]));
    }

    private static function scopeLabel(string $scope): string
    {
        return match ($scope) {
            'b2c' => 'B2C à confirmer',
            'b2b_france' => 'B2B France à confirmer',
            'b2b_international' => 'B2B international à confirmer',
            default => 'Périmètre à déterminer',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListElectronicReports::route('/'),
            'view' => ViewElectronicReport::route('/{record}'),
        ];
    }
}
