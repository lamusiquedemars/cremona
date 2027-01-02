<?php

namespace App\Filament\Resources\ElectronicReports\Pages;

use App\Filament\Resources\ElectronicReports\ElectronicReportResource;
use App\Models\User;
use App\Services\ElectronicReportingManager;
use App\Services\ElectronicReportingQualificationRecorder;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use LogicException;
use Throwable;

class ViewElectronicReport extends ViewRecord
{
    protected static string $resource = ElectronicReportResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'E-reporting — '.($this->record->invoice?->reference ?: '#'.$this->record->id);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordQualification')
                ->label('Renseigner la qualification')
                ->authorize(fn (): bool => ElectronicReportResource::canEdit($this->record))
                ->modalDescription('Ces informations sont déclaratives et conservées dans un historique. Elles ne valident pas la règle fiscale et ne transmettent aucune donnée.')
                ->schema([
                    Select::make('operation_nature')->label('Nature de l’opération')->options(ElectronicReportingQualificationRecorder::NATURES)->required(),
                    Select::make('recipient_tax_status')->label('Statut TVA du destinataire')->options(ElectronicReportingQualificationRecorder::RECIPIENTS)->required(),
                    Select::make('vat_exigibility')->label('Exigibilité de la TVA')->options(ElectronicReportingQualificationRecorder::EXIGIBILITY)->required(),
                ])
                ->action(function (array $data, ElectronicReportingQualificationRecorder $recorder): void {
                    $actor = auth()->user();
                    abort_unless($actor instanceof User, 403);
                    $recorder->record($this->record, $actor, $data);
                    $this->record->refresh();
                    Notification::make()->title('Qualification enregistrée')->body('La vérification fiscale reste nécessaire.')->success()->send();
                }),
            Action::make('previewInSuperPdp')
                ->label('Prévisualiser dans Super PDP')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->visible(fn (): bool => in_array($this->record->status, ['pending_review', 'previewed'], true))
                ->requiresConfirmation()
                ->modalDescription('Consulte les données agrégées par Super PDP pour la période concernée. Cette action ne crée ni ne transmet de déclaration.')
                ->action(function (ElectronicReportingManager $manager): void {
                    try {
                        $preview = $manager->preview($this->record);
                        $this->record->refresh();
                        if (($preview['status'] ?? null) === 'empty') {
                            Notification::make()->title('Aucune donnée à prévisualiser pour cette période')->warning()->send();
                        } else {
                            Notification::make()->title('Aperçu Super PDP enregistré')->success()->send();
                        }
                    } catch (LogicException $exception) {
                        Notification::make()->title('Aperçu impossible')->body($exception->getMessage())->danger()->send();
                    } catch (Throwable) {
                        Notification::make()->title('Aperçu impossible')->body('Super PDP a renvoyé une erreur technique. Aucune déclaration n’a été créée.')->danger()->send();
                    }
                }),
        ];
    }
}
