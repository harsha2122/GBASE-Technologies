<?php

namespace Tests\Feature;

use App\Filament\Resources\PageResource\Pages\EditPageSections;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\EquipmentPagesSeeder;
use Database\Seeders\HomePageSeeder;
use Database\Seeders\SimplePagesSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CmsPageContentTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Storage::fake('public');
        $this->withoutVite();
    }

    public function test_each_seeded_page_renders_its_saved_cms_heading(): void
    {
        $this->seed([HomePageSeeder::class, SimplePagesSeeder::class, EquipmentPagesSeeder::class]);

        foreach (Page::with('sections')->get() as $page) {
            $section = $page->sections->firstWhere('section_key', match ($page->slug) {
                'home' => 'hero',
                'knowledge-articles', 'knowledge-videos' => 'listing_header',
                default => 'page_header',
            });
            $heading = 'Edited CMS heading for '.$page->slug;
            $section->update(['content' => array_replace($section->content, ['heading' => $heading])]);

            $this->get($page->publicUrl())->assertOk()->assertSeeText($heading);

            $page->update(['is_published' => false]);
            $this->get($page->publicUrl())->assertNotFound();
        }

        $this->get('/index.html')->assertRedirect('/');
    }

    public function test_cutting_card_edit_reaches_the_public_page_and_survives_reseeding(): void
    {
        $this->seed(EquipmentPagesSeeder::class);
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Page::where('slug', 'process-cutting')->firstOrFail();
        $editor = Livewire::test(EditPageSections::class, ['record' => $page->getKey()]);
        $cardKey = array_key_first($editor->get('data.sections.equipment_cards.content.cards'));
        $heading = 'Updated WPS-800 cutting machine';

        $editor->set("data.sections.equipment_cards.content.cards.{$cardKey}.heading", $heading)
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Page content updated');

        $this->seed(EquipmentPagesSeeder::class);

        $this->get('/process/cutting.html')
            ->assertOk()
            ->assertSeeText($heading)
            ->assertDontSeeText('WPS-800 Multifunctional Vegetable Cutter')
            ->assertSeeText('Cutting Shapes: Slice-Shred-Cube');
    }
}
