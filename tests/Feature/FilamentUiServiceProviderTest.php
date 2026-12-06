<?php

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

it('uses slide-overs for editing actions and allows local modal and duration overrides', function (): void {
    expect(CreateAction::make()->isModalSlideOver())->toBeTrue();
    expect(EditAction::make()->isModalSlideOver())->toBeTrue();
    expect(DeleteAction::make()->isModalSlideOver())->toBeFalse();
    expect(Action::make('details')->isModalClosedByClickingAway())->toBeFalse();
    expect(Action::make('details')->closeModalByClickingAway()->isModalClosedByClickingAway())->toBeTrue();
    expect(Notification::make()->getDuration())->toBe(10_000);
    expect(Notification::make()->duration(2_000)->getDuration())->toBe(2_000);
});

it('applies table presentation defaults without making computed columns queryable', function (): void {
    $table = Table::make(new TableWidget);

    expect($table->hasReorderableColumns())->toBeTrue();
    expect($table->getColumnManagerColumns())->toBe(2);
    expect($table->getFiltersLayout())->toBe(FiltersLayout::Modal);
    expect($table->getFiltersFormWidth())->toBe(Width::Small);
    expect($table->getFiltersTriggerAction()->isModalSlideOver())->toBeTrue();
    expect($table->getFiltersTriggerAction()->isModalClosedByClickingAway())->toBeTrue();
    expect($table->getPaginationPageOptions())->toBe([10, 25, 50]);
    expect($table->getDefaultPaginationPageOption())->toBe(25);
    expect($table->paginationPageOptions([15, 30])->getDefaultPaginationPageOption())->toBe(15);

    $column = TextColumn::make('computed_total');
    expect($column->isToggleable())->toBeTrue();
    expect($column->isSearchable())->toBeFalse();
    expect($column->isSortable())->toBeFalse();
});

it('keeps explicit translations and small local selects while providing a focused editor toolbar', function (): void {
    app()->setLocale('ar');

    $language = Select::make('language')->label(__('core::messages.language'));
    expect($language->getLabel())->toBe('اللغة');
    expect($language->isSearchable())->toBeFalse();
    expect($language->isPreloaded())->toBeFalse();

    $editor = RichEditor::make('body');
    Schema::make(new TableWidget)->components([$editor])->getComponents();

    $toolbar = array_merge(...$editor->getToolbarButtons());
    expect($toolbar)->toContain('alignStart', 'alignEnd');
    expect($toolbar)->not->toContain('attachFiles');
});
