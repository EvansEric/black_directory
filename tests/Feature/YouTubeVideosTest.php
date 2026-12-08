<?php

use App\Models\Business;
use App\Models\User;
use Livewire\Livewire;

function videoBusiness(array $overrides = []): Business
{
    return Business::create([
        'user_id' => User::factory()->create()->id,
        'name' => 'Video Business',
        'category' => 'Retail & Fashion',
        'location' => 'Atlanta, GA',
        'city' => 'Atlanta',
        'state' => 'GA',
        'address' => '123 Main St',
        'zip' => '30303',
        'description' => 'A business with helpful videos.',
        'is_verified' => true,
        ...$overrides,
    ]);
}

it('saves YouTube videos when creating a business listing', function () {
    $owner = User::factory()->create();

    Livewire::actingAs($owner)
        ->test('add-business-modal')
        ->set('name', 'New Video Business')
        ->set('category', 'Professional Services')
        ->set('description', 'A new business with videos.')
        ->set('youtubeVideos', [
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'https://youtu.be/9bZkp7q19f0',
            '',
        ])
        ->call('setAddressFromAutocomplete', '123 Main St', 'Atlanta', 'GA', '30303', 33.75, -84.39)
        ->call('save')
        ->assertHasNoErrors();

    expect(Business::where('name', 'New Video Business')->firstOrFail()->youtube_videos)->toBe([
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://youtu.be/9bZkp7q19f0',
    ]);
});

it('saves and edits up to three YouTube video URLs', function () {
    $business = videoBusiness();
    $urls = [
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://youtu.be/9bZkp7q19f0',
        'https://www.youtube.com/shorts/aqz-KE-bpKQ',
    ];

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSeeHtml('data-youtube-videos-field')
        ->set('youtubeVideos', $urls)
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh()->youtube_videos)->toBe($urls);

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->assertSet('youtubeVideos.1', $urls[1])
        ->set('youtubeVideos.2', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh()->youtube_videos)->toBe(array_slice($urls, 0, 2));
});

it('rejects non-YouTube URLs and more than three videos', function () {
    $business = videoBusiness();

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('youtubeVideos', ['https://vimeo.com/123456', '', ''])
        ->call('save')
        ->assertHasErrors(['youtubeVideos.0']);

    Livewire::actingAs($business->user)
        ->test('add-business-modal')
        ->call('editBusiness', $business->id)
        ->set('youtubeVideos', [
            'https://youtu.be/dQw4w9WgXcQ',
            'https://youtu.be/9bZkp7q19f0',
            'https://youtu.be/aqz-KE-bpKQ',
            'https://youtu.be/ScMzIvxBSi4',
        ])
        ->call('save')
        ->assertHasErrors(['youtubeVideos']);
});

it('renders saved videos on the directory details and business profile', function () {
    $business = videoBusiness([
        'youtube_videos' => [
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'https://youtu.be/9bZkp7q19f0',
        ],
    ]);

    Livewire::test('business-details-modal')
        ->call('open', $business->id)
        ->assertSeeHtml('data-youtube-videos')
        ->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
        ->assertSee('youtube-nocookie.com/embed/9bZkp7q19f0', false);

    $this->get(route('businesses.show', $business))
        ->assertOk()
        ->assertSeeHtml('data-youtube-videos');
});
