<?php

use Brain\Monkey\Functions;
use YourStoryz\Api\Gateway;
use YourStoryz\Api\GatewayProvider;
use YourStoryz\Api\SourceStory;
use YourStoryz\Settings;
use YourStoryz\Source;
use YourStoryz\SourceSettings;
use YourStoryz\StoryCatalog;
use YourStoryz\Vendor\Saloon\Http\Faking\MockClient;
use YourStoryz\Vendor\Saloon\Http\Faking\MockResponse;
use YourStoryz\Vendor\Saloon\Http\PendingRequest;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Companies\GetDepartments;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Companies\GetStories as CompanyStories;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Departments\GetStories as DepartmentStories;
use YourStoryz\Vendor\YourStoryz\PhpSdk\YourStoryz;

function catalogStory(int $id): array
{
    return ['id' => $id, 'title' => 'Story '.$id] + storyFixture(1313);
}

beforeEach(function () {
    $this->transients = [];
    $this->requests = [];

    Functions\when('get_option')->alias(fn ($key, $default = false) => $key === 'yourstoryz_token' ? 'secret' : $default);
    Functions\when('get_transient')->alias(fn ($key) => $this->transients[$key] ?? false);
    Functions\when('set_transient')->alias(function ($key, $value) {
        $this->transients[$key] = $value;

        return true;
    });
    Functions\when('delete_transient')->alias(function ($key) {
        unset($this->transients[$key]);

        return true;
    });

    $this->mocks = [
        CompanyStories::class => MockResponse::make(storyFixtures()),
        GetDepartments::class => MockResponse::make(['data' => [['id' => 5, 'name' => 'IBC 2025'], ['id' => 6, 'name' => 'C7 Academy']]]),
        DepartmentStories::class => fn (PendingRequest $pendingRequest) => MockResponse::make(['data' => str_contains($pendingRequest->getUrl(), '/departments/5/')
            ? [catalogStory(5001)]
            : [catalogStory(6001), catalogStory(6002)]]),
    ];
    $this->catalog = function () {
        $gateways = new GatewayProvider(new Settings, fn (string $token) => new Gateway($token, function (string $token) {
            $mockClient = new MockClient($this->mocks);
            $connector = (new YourStoryz($token))->withMockClient($mockClient);
            $connector->middleware()->onRequest(function (PendingRequest $pendingRequest) {
                $this->requests[] = $pendingRequest->getUrl();
            });

            return $connector;
        }));

        return new StoryCatalog($gateways, new SourceSettings($gateways));
    };
    $this->departments = fn (array $stories): array => array_map(
        fn (SourceStory $sourceStory): string => $sourceStory->id.':'.($sourceStory->departmentName ?: 'company'),
        $stories,
    );
});

it('fetches only the company stories by default', function () {
    $result = ($this->catalog)()->load(new Source(116));

    expect($result['stories'])->toHaveCount(3)
        ->and($result['skipped'])->toBe(2)
        ->and(array_column($result['stories'], 'departmentId'))->toBe([null, null, null])
        ->and($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toEndWith('/companies/116/stories');
});

it('adds the stories of every department with its name', function () {
    $result = ($this->catalog)()->load(new Source(116, true, Source::DEPARTMENTS_ALL));

    expect(($this->departments)($result['stories']))->toBe([
        '1313:company',
        '1023:company',
        '1697:company',
        '5001:IBC 2025',
        '6001:C7 Academy',
        '6002:C7 Academy',
    ]);
});

it('fetches only the selected departments and skips one that no longer exists', function () {
    $result = ($this->catalog)()->load(new Source(116, false, Source::DEPARTMENTS_SELECTED, [6, 99]));

    expect(($this->departments)($result['stories']))->toBe(['6001:C7 Academy', '6002:C7 Academy'])
        ->and($this->requests)->toHaveCount(2)
        ->and($this->requests[0])->toEndWith('/companies/116/departments')
        ->and($this->requests[1])->toEndWith('/departments/6/stories');
});

it('keeps a story once when two endpoints return it', function () {
    $this->mocks[DepartmentStories::class] = MockResponse::make([storyFixture(1313), catalogStory(5001)]);

    $result = ($this->catalog)()->load(new Source(116, true, Source::DEPARTMENTS_SELECTED, [5]));

    expect(array_column($result['stories'], 'id'))->toHaveCount(4)
        ->and(array_count_values(array_column($result['stories'], 'id'))[1313])->toBe(1);
});

it('caches plain arrays per source and fetches again after a refresh', function () {
    $catalog = ($this->catalog)();
    $source = new Source(116, true, Source::DEPARTMENTS_SELECTED, [5]);

    $catalog->load($source);
    $catalog->load($source);

    expect($this->requests)->toHaveCount(3)
        ->and(serialize($this->transients))->not->toContain('O:');

    $catalog->load(new Source(116));

    expect($this->requests)->toHaveCount(4);

    $catalog->refresh($source);
    $catalog->load($source);

    expect($this->requests)->toHaveCount(7);
});

it('ignores rows written by an older cache version', function () {
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = ['broken'];

    expect(($this->catalog)()->load(new Source(116))['stories'])->toHaveCount(3);
});
