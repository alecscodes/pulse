<?php

use App\Models\Monitor;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

beforeEach(fn () => Queue::fake());

it('can create a monitor with all fields filled through browser E2E', function () {
    $user = User::factory()->withoutTwoFactor()->create([
        'email' => 'e2e@example.com',
        'password' => 'password',
    ]);

    actingAs($user);

    $page = visit('/monitors/create')
        ->assertNoJavaScriptErrors();

    // Fill basic information
    $page->type('name', 'E2E Test Monitor')
        ->type('url', 'https://example.com')
        ->click('POST') // Select POST method
        ->type('check_interval', '120');

    // Fill first header (first input with placeholder "Header Name")
    $page->type('input[placeholder="Header Name"]', 'Authorization')
        ->type('input[placeholder="Header Value"]', 'Bearer token123');

    // Add second header
    $page->click('Add Header');

    // Fill second header - type in the newly added header inputs
    $page->type('input[placeholder="Header Name"] >> nth=1', 'Content-Type')
        ->type('input[placeholder="Header Value"] >> nth=1', 'application/json');

    // Fill first parameter
    $page->type('input[placeholder="Parameter Name"]', 'param1')
        ->type('input[placeholder="Parameter Value"]', 'value1');

    // Add second parameter
    $page->click('Add Parameter')
        ->type('input[placeholder="Parameter Name"] >> nth=1', 'param2')
        ->type('input[placeholder="Parameter Value"] >> nth=1', 'value2');

    // Enable content validation
    $page->click('Enable Content Validation')
        ->type('expected_title', 'Example Domain')
        ->type('expected_content', 'This domain is for use in illustrative examples');

    // Submit form
    $page->click('Create Monitor')
        ->assertSee('Monitor created successfully')
        ->assertPathIs('/monitors/*');

    // Verify monitor was created with all fields
    $monitor = Monitor::where('name', 'E2E Test Monitor')->where('user_id', $user->id)->first();
    expect($monitor)->not->toBeNull();
    expect($monitor->name)->toBe('E2E Test Monitor');
    expect($monitor->type)->toBe('website');
    expect($monitor->url)->toBe('https://example.com');
    expect($monitor->method)->toBe('POST');
    expect($monitor->check_interval)->toBe(120);
    expect($monitor->enable_content_validation)->toBeTrue();
    expect($monitor->expected_title)->toBe('Example Domain');
    expect($monitor->expected_content)->toBe('This domain is for use in illustrative examples');
    expect($monitor->is_active)->toBeTrue();

    expect($monitor->headers)->toBe(['Authorization' => 'Bearer token123', 'Content-Type' => 'application/json']);
    expect($monitor->parameters)->toBe(['param1' => 'value1', 'param2' => 'value2']);
});

it('can edit a monitor with all fields through browser E2E', function () {
    $user = User::factory()->withoutTwoFactor()->create([
        'email' => 'e2e-edit@example.com',
        'password' => 'password',
    ]);

    $monitor = Monitor::factory()->create([
        'user_id' => $user->id,
        'name' => 'Original Monitor',
        'type' => 'website',
        'url' => 'https://original.com',
        'method' => 'GET',
        'headers' => ['Old-Header' => 'old-value'],
        'parameters' => ['old-param' => 'old-value'],
        'enable_content_validation' => false,
        'is_active' => true,
        'check_interval' => 60,
    ]);

    actingAs($user);

    $page = visit("/monitors/{$monitor->id}/edit")
        ->assertNoJavaScriptErrors();

    // Update basic information
    $page->clear('name')
        ->type('name', 'Updated E2E Monitor')
        ->clear('url')
        ->type('url', 'https://updated.example.com')
        ->click('POST') // Change method to POST
        ->clear('check_interval')
        ->type('check_interval', '180');

    // Update first header (clear existing and type new)
    $page->type('input[placeholder="Header Name"] >> nth=0', 'New-Auth')
        ->type('input[placeholder="Header Value"] >> nth=0', 'Bearer new-token');

    // Add second header
    $page->click('Add Header')
        ->type('input[placeholder="Header Name"] >> nth=1', 'X-Custom-Header')
        ->type('input[placeholder="Header Value"] >> nth=1', 'custom-value');

    // Update first parameter
    $page->type('input[placeholder="Parameter Name"] >> nth=0', 'new_param')
        ->type('input[placeholder="Parameter Value"] >> nth=0', 'new_value');

    // Add second parameter
    $page->click('Add Parameter')
        ->type('input[placeholder="Parameter Name"] >> nth=1', 'another_param')
        ->type('input[placeholder="Parameter Value"] >> nth=1', 'another_value');

    // Enable content validation with new values
    $page->click('Enable Content Validation')
        ->type('expected_title', 'Updated Title')
        ->type('expected_content', 'Updated content');

    // Submit form
    $page->click('Update Monitor')
        ->assertSee('Monitor updated successfully')
        ->assertPathIs("/monitors/{$monitor->id}");

    // Verify all changes were saved
    $monitor->refresh();
    expect($monitor->name)->toBe('Updated E2E Monitor');
    expect($monitor->type)->toBe('website');
    expect($monitor->url)->toBe('https://updated.example.com');
    expect($monitor->method)->toBe('POST');
    expect($monitor->check_interval)->toBe(180);
    expect($monitor->enable_content_validation)->toBeTrue();
    expect($monitor->expected_title)->toBe('Updated Title');
    expect($monitor->expected_content)->toBe('Updated content');
    expect($monitor->is_active)->toBeTrue();
    expect($monitor->headers)->toBe(['New-Auth' => 'Bearer new-token', 'X-Custom-Header' => 'custom-value']);
    expect($monitor->parameters)->toBe(['new_param' => 'new_value', 'another_param' => 'another_value']);
});

it('can turn a website monitor into a server monitor through browser E2E', function () {
    $user = User::factory()->create();
    $monitor = Monitor::factory()->create([
        'user_id' => $user->id,
        'type' => 'website',
        'url' => 'https://example.com',
        'method' => 'GET',
    ]);

    actingAs($user);

    visit("/monitors/{$monitor->id}/edit")
        ->assertSee('HTTP Method')
        ->click('button:text-is("IP")')
        ->assertDontSee('HTTP Method')
        ->clear('url')
        ->type('url', '192.0.2.10')
        ->click('Update Monitor')
        ->assertSee('Monitor updated successfully')
        ->assertNoJavaScriptErrors();

    $monitor->refresh();
    expect($monitor->type)->toBe('ip');
    expect($monitor->url)->toBe('192.0.2.10');
});
