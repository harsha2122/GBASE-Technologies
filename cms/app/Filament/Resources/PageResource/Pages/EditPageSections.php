<?php

namespace App\Filament\Resources\PageResource\Pages;

use App\Filament\Resources\PageResource;
use App\Filament\SectionFormSchemas;
use Filament\Actions\Action;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

class EditPageSections extends ResourcePage implements HasForms
{
    use InteractsWithForms;
    use InteractsWithRecord;

    protected static string $resource = PageResource::class;

    protected static string $view = 'filament.resources.page-resource.pages.edit-page-sections';

    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->form->fill([
            'sections' => $this->record->sections()
                ->orderBy('sort_order')
                ->get()
                ->mapWithKeys(fn ($section) => [
                    $section->section_key => ['content' => $section->content ?? []],
                ])
                ->toArray(),
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Edit Content: '.$this->record->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewPage')
                ->label('View Page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url($this->record->publicUrl())
                ->openUrlInNewTab(),
        ];
    }

    public function form(Form $form): Form
    {
        $sections = $this->record->sections()->orderBy('sort_order')->get();

        return $form
            ->schema([
                Tabs::make('Sections')
                    ->tabs(
                        $sections->map(
                            fn ($section) => Tab::make($section->label)
                                ->schema(SectionFormSchemas::forType(
                                    $section->section_type,
                                    "sections.{$section->section_key}"
                                ))
                        )->toArray()
                    )
                    ->persistTabInQueryString(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();

        DB::transaction(function () use ($state): void {
            foreach ($this->record->sections()->get() as $section) {
                $content = $state['sections'][$section->section_key]['content'] ?? null;

                if (is_array($content)) {
                    $section->update(['content' => $content]);
                }
            }
        });

        Notification::make()
            ->title('Page content updated')
            ->success()
            ->send();
    }
}
