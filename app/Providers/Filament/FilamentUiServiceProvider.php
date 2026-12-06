<?php

namespace App\Providers\Filament;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\Column;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Support\ServiceProvider;

final class FilamentUiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Action::configureUsing(static function (Action $action): void {
            $action->closeModalByClickingAway(false);
        });

        CreateAction::configureUsing(static function (CreateAction $action): void {
            $action->slideOver();
        });

        EditAction::configureUsing(static function (EditAction $action): void {
            $action->slideOver();
        });

        Table::configureUsing(static function (Table $table): void {
            $table
                ->reorderableColumns()
                ->columnManagerColumns(2)
                ->columnManagerTriggerAction(static fn (Action $action): Action => $action->button())
                ->filtersLayout(FiltersLayout::Modal)
                ->filtersFormWidth(Width::Small)
                ->filtersTriggerAction(static fn (Action $action): Action => $action
                    ->button()
                    ->slideOver()
                    ->closeModalByClickingAway())
                ->paginationPageOptions([10, 25, 50])
                ->defaultPaginationPageOption(
                    static fn (Table $table): ?int => in_array(25, $table->getPaginationPageOptions(), true) ? 25 : null,
                );
        });

        Column::configureUsing(static function (Column $column): void {
            $column->toggleable();
        });

        Notification::configureUsing(static function (Notification $notification): void {
            $notification->duration(10_000);
        });

        RichEditor::configureUsing(static function (RichEditor $editor): void {
            $editor
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'link'],
                    ['h2', 'h3'],
                    ['alignStart', 'alignCenter', 'alignEnd'],
                    ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
                    ['undo', 'redo'],
                ])
                ->columnSpanFull();
        });
    }
}
