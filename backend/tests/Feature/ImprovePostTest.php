<?php

namespace Tests\Feature;

use App\Models\BrandProfile;
use App\Models\Publication;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImprovePostTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_improve_sends_exact_webhook_payload_and_updates_database()
    {
        // 1. Arrange user, workspace, brand profile, and post
        $user = User::factory()->create();

        $workspace = Workspace::create([
            'user_id'     => $user->id,
            'name'        => 'Test Brand Workspace',
            'description' => 'Workspace for testing',
        ]);

        BrandProfile::create([
            'workspace_id'    => $workspace->id,
            'brand_name'      => 'Acme Corp',
            'brand_tone'      => 'Professional & Energetic',
            'language'        => 'fr',
            'industry'        => 'Tech',
            'target_audience' => 'Developers',
        ]);

        $publication = Publication::create([
            'workspace_id' => $workspace->id,
            'title'        => 'Old Title',
            'body'         => 'Old Content',
            'media_urls'   => ['https://example.com/old-image.png'],
            'platform'     => 'linkedin',
            'status'       => 'draft',
        ]);

        // Mock n8n HTTP response
        Http::fake([
            '*' => Http::response([
                'success' => true,
                'posts'   => [
                    [
                        'title'     => 'Improved New Title',
                        'content'   => 'Improved New Content',
                        'image_url' => 'https://example.com/new-image.png',
                    ]
                ]
            ], 200)
        ]);

        // 2. Act: Call POST /api/posts/{id}/improve
        $response = $this->actingAs($user)
            ->postJson("/api/posts/{$publication->id}/improve", [
                'target'             => 'both',
                'custom_instruction' => 'Make it more engaging',
            ]);

        // 3. Assert Response
        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Post amélioré avec succès !',
            ])
            ->assertJsonPath('publication.title', 'Improved New Title')
            ->assertJsonPath('publication.body', 'Improved New Content')
            ->assertJsonPath('publication.media_urls.0', 'https://example.com/new-image.png');

        // 4. Assert Database update
        $this->assertDatabaseHas('publications', [
            'id'    => $publication->id,
            'title' => 'Improved New Title',
            'body'  => 'Improved New Content',
        ]);

        $publication->refresh();
        $this->assertEquals(['https://example.com/new-image.png'], $publication->media_urls);
        $this->assertEquals('Improved New Content', $publication->content);
        $this->assertEquals('https://example.com/new-image.png', $publication->image_url);

        // 5. Assert Outgoing Http Payload sent to n8n
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) use ($publication) {
            $data = $request->data();

            return $data['target'] === 'both'
                && $data['custom_instruction'] === 'Make it more engaging'
                && $data['current_title'] === 'Old Title'
                && $data['current_content'] === 'Old Content'
                && $data['current_image_url'] === 'https://example.com/old-image.png'
                && isset($data['brand_context'])
                && $data['brand_context']['brand_name'] === 'Acme Corp'
                && $data['brand_context']['brand_tone'] === 'Professional & Energetic'
                && $data['brand_context']['language'] === 'fr';
        });
    }

    public function test_workspace_publication_improve_route_works()
    {
        $user = User::factory()->create();

        $workspace = Workspace::create([
            'user_id' => $user->id,
            'name'    => 'Test Workspace',
        ]);

        $publication = Publication::create([
            'workspace_id' => $workspace->id,
            'title'        => 'Caption Only Old',
            'body'         => 'Original caption text',
            'status'       => 'draft',
        ]);

        Http::fake([
            '*' => Http::response([
                'success' => true,
                'posts'   => [
                    [
                        'title'     => 'Caption Only Old',
                        'content'   => 'Upgraded caption text',
                        'image_url' => null,
                    ]
                ]
            ], 200)
        ]);

        $response = $this->actingAs($user)
            ->postJson("/api/workspaces/{$workspace->id}/publications/{$publication->id}/improve", [
                'target'             => 'caption',
                'custom_instruction' => 'Fix grammar',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('publication.body', 'Upgraded caption text');

        $this->assertDatabaseHas('publications', [
            'id'   => $publication->id,
            'body' => 'Upgraded caption text',
        ]);
    }
}
