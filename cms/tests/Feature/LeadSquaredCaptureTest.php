<?php

namespace Tests\Feature;

use App\Jobs\CaptureLeadSquaredInquiry;
use App\Models\Article;
use App\Models\Inquiry;
use App\Models\Page;
use Database\Seeders\EquipmentPagesSeeder;
use Database\Seeders\HomePageSeeder;
use Database\Seeders\SimplePagesSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeadSquaredCaptureTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_every_seeded_cms_page_renders_enquiry_and_newsletter_forms(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Storage::fake('public');
        $this->withoutVite();
        $this->seed([HomePageSeeder::class, SimplePagesSeeder::class, EquipmentPagesSeeder::class]);

        foreach (Page::all() as $page) {
            $this->get($page->publicUrl())
                ->assertOk()
                ->assertSee('action="'.route('inquiries.store').'" data-inquiry-form', false)
                ->assertSee('name="page_source"', false)
                ->assertSee('name="submission_type" value="newsletter"', false);
        }
    }

    public function test_newsletter_form_sends_email_only_to_leadsquared(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'services.turnstile.enabled' => false,
            'services.leadsquared.access_key' => 'test-access',
            'services.leadsquared.secret_key' => 'test-secret',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://api-in21.leadsquared.com/*' => Http::response(['Status' => 'Success'])]);
        Queue::fake();

        $this->postJson(route('inquiries.store'), ['submission_type' => 'newsletter', 'email' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        Queue::assertNothingPushed();

        $this->postJson(route('inquiries.store'), ['submission_type' => 'newsletter', 'email' => 'Subscriber@example.com'])
            ->assertOk()
            ->assertJsonPath('message', 'Thank you for signing up for updates.');

        $this->assertDatabaseHas('inquiries', ['page_source' => 'newsletter', 'email' => 'subscriber@example.com']);
        Queue::pushed(CaptureLeadSquaredInquiry::class)->sole()->handle();

        Http::assertSent(fn (Request $request): bool => $request->data() === [
            ['Attribute' => 'SearchBy', 'Value' => 'EmailAddress'],
            ['Attribute' => 'EmailAddress', 'Value' => 'subscriber@example.com'],
        ]);
    }

    public function test_knowledge_centre_pages_render_an_enquiry_form_with_the_correct_source(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        $article = Article::create([
            'title' => 'Cutting machine guide',
            'body' => 'An introduction to cutting machines.',
            'is_published' => true,
        ]);

        foreach (['knowledge-articles.html', 'knowledge-videos.html', 'knowledge-articles/'.$article->slug] as $source) {
            $this->get('/'.$source)
                ->assertOk()
                ->assertSee('action="'.route('inquiries.store').'" data-inquiry-form', false)
                ->assertSee('name="page_source" type="hidden" value="'.$source.'"', false);
        }
    }

    public function test_saved_enquiry_is_queued_once_and_sent_to_leadsquared(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'services.turnstile.enabled' => false,
            'services.leadsquared.access_key' => 'test-access',
            'services.leadsquared.secret_key' => 'test-secret',
        ]);

        $endpoint = 'https://api-in21.leadsquared.com/v2/LeadManagement.svc/Lead.Capture';
        Http::preventStrayRequests();
        Http::fake([$endpoint.'?*' => Http::response(['Status' => 'Success'])]);
        Queue::fake();

        $payload = [
            'name' => 'Example Customer',
            'email' => 'EXAMPLE@example.com',
            'company' => 'Example Company',
            'phone' => '+919876543210',
            'message' => 'Please send me the cutting machine specifications.',
        ];

        $this->postJson(route('inquiries.store'), ['name' => 'Invalid'])
            ->assertUnprocessable();
        Queue::assertNothingPushed();

        $this->postJson(route('inquiries.store'), $payload)->assertOk()->assertJsonPath('success', true);
        $this->postJson(route('inquiries.store'), $payload)->assertOk()->assertJsonPath('success', true);

        $inquiry = Inquiry::sole();
        $job = Queue::pushed(CaptureLeadSquaredInquiry::class)->sole();
        $this->assertSame($inquiry->id, $job->inquiryId);
        $this->assertSame('database', $job->connection);
        $this->assertSame('leadsquared', $job->queue);
        Http::assertNothingSent();

        $job->handle();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === $endpoint.'?accessKey=test-access&secretKey=test-secret'
            && $request->data() === [
                ['Attribute' => 'SearchBy', 'Value' => 'EmailAddress'],
                ['Attribute' => 'EmailAddress', 'Value' => 'example@example.com'],
                ['Attribute' => 'FirstName', 'Value' => 'Example Customer'],
                ['Attribute' => 'Phone', 'Value' => '+919876543210'],
                ['Attribute' => 'Company', 'Value' => 'Example Company'],
            ]);
    }
}
