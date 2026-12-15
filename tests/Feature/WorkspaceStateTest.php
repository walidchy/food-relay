<?php

namespace Tests\Feature;

use Tests\TestCase;

class WorkspaceStateTest extends TestCase
{
    public function test_workspace_presents_a_loading_state_before_the_browser_bundle_runs(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertSee('Opening workspace…')->assertSee('Enable JavaScript to open your workspace.');
        $this->get('/', ['Accept-Language' => 'fr'])->assertOk()->assertSee('Ouverture de l’espace de travail…');
    }

    public function test_missing_pages_use_a_localized_404_and_leave_json_responses_available(): void
    {
        config(['app.debug' => false]);

        $this->get('/missing/workspace-page')->assertNotFound()->assertSee('Page not found')
            ->assertSee('href="/"', false)->assertSee('Back to workspace');
        $this->get('/missing/workspace-page', ['Accept-Language' => 'fr-CA'])->assertNotFound()->assertSee('Page introuvable');
        $this->getJson('/api/not-a-route')->assertNotFound()->assertJsonStructure(['message']);
    }
}
