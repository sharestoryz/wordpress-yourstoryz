<?php

use YourStoryz\Api\Gateway;
use YourStoryz\Api\StoryMapper;
use YourStoryz\Vendor\Saloon\Http\Faking\MockClient;
use YourStoryz\Vendor\Saloon\Http\Faking\MockResponse;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Companies\GetStories as CompanyStories;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Departments\GetStories as DepartmentStories;
use YourStoryz\Vendor\YourStoryz\PhpSdk\YourStoryz;

it('maps a video story with news and social contents', function () {
    $story = (new StoryMapper)->map(storyFixture(1313));

    expect($story->id)->toBe(1313)
        ->and($story->author)->toBe('Voorbeeldauteur')
        ->and($story->video->orientation)->toBe('horizontal')
        ->and($story->video->contents)->toHaveCount(4)
        ->and($story->video->contents[0]->lang)->toBe('en')
        ->and($story->video->contents[0]->type)->toBe('social')
        ->and($story->video->contents[0]->content)->toBeString()
        ->and($story->video->contents[0]->hashtags)->toBeArray();
});

it('maps a video without contents', function () {
    expect((new StoryMapper)->map(storyFixture(1023))->video->contents)->toBe([]);
});

it('keeps a null orientation null', function () {
    expect((new StoryMapper)->map(storyFixture(1697))->video->orientation)->toBeNull();
});

it('skips media stories', function () {
    $media = array_values(array_filter(storyFixtures(), fn (array $story): bool => $story['video'] === null))[0];

    expect((new StoryMapper)->map($media))->toBeNull();
});

it('tolerates a missing author', function () {
    $story = storyFixture(1697);
    unset($story['author']);

    expect((new StoryMapper)->map($story)->author)->toBeNull()
        ->and((new StoryMapper)->map(['id' => 1, 'video' => ['id' => 2]])->video->contents)->toBe([]);
});

it('counts video and media stories in the fixture', function () {
    $mapped = array_map((new StoryMapper)->map(...), storyFixtures());

    expect(array_filter($mapped))->toHaveCount(3);
});

it('keeps the department a story was fetched from', function () {
    $mapper = new StoryMapper;

    expect($mapper->map(storyFixture(1313))->departmentId)->toBeNull()
        ->and($mapper->map(storyFixture(1313))->departmentName)->toBe('')
        ->and($mapper->map(storyFixture(1313), ['id' => 5, 'name' => 'IBC 2025'])->departmentId)->toBe(5)
        ->and($mapper->map(storyFixture(1313), ['id' => 5, 'name' => 'IBC 2025'])->departmentName)->toBe('IBC 2025');
});

it('fetches the stories of a company or a department from its own endpoint', function (string $method, string $request) {
    $mockClient = new MockClient([$request => MockResponse::make(['data' => storyFixtures()])]);
    $gateway = new Gateway('token', fn (string $token) => (new YourStoryz($token))->withMockClient($mockClient));

    expect($gateway->{$method}(116))->toHaveCount(count(storyFixtures()));
    $mockClient->assertSent($request);
})->with([
    'company' => ['companyStories', CompanyStories::class],
    'department' => ['departmentStories', DepartmentStories::class],
]);
