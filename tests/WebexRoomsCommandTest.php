<?php

namespace Fabamb\LaravelWebex\Test;

use Fabamb\LaravelWebex\Console\Commands\WebexRoomsCommand;
use GuzzleHttp\Psr7\Response;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Tester\CommandTester;

class WebexRoomsCommandTest extends TestCase
{
    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new TestContainer;
        $this->container->instance('config', new TestConfigRepository([
            'services' => ['webex' => [
                'url' => 'https://webex.test/v1/messages',
                'token' => 'configured-token',
            ]],
        ]));
        Container::setInstance($this->container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);

        parent::tearDown();
    }

    public function test_it_follows_pagination_and_filters_rooms_by_title(): void
    {
        $command = new TestWebexRoomsCommand([
            'https://webex.test/v1/rooms?max=1000' => new Response(200, [
                'Link' => '<https://webex.test/v1/rooms?cursor=abc>; rel="next"',
            ], json_encode(['items' => [
                ['id' => 'room-1', 'title' => 'CatalogoTR Alerts', 'type' => 'group'],
                ['id' => 'room-2', 'title' => 'Other', 'type' => 'group'],
            ]])),
            'https://webex.test/v1/rooms?cursor=abc' => new Response(200, [], json_encode(['items' => [
                ['id' => 'room-3', 'title' => 'catalogotr dev', 'type' => 'group'],
            ]])),
        ]);
        $command->setLaravel($this->container);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute(['name' => 'CATALOGOTR']);

        $this->assertSame(WebexRoomsCommand::SUCCESS, $exitCode);
        $this->assertSame(['configured-token', 'configured-token'], $command->sentTokens);
        $this->assertStringContainsString('room-1', $tester->getDisplay());
        $this->assertStringContainsString('room-3', $tester->getDisplay());
        $this->assertStringNotContainsString('room-2', $tester->getDisplay());
    }

    public function test_it_fails_when_no_room_matches(): void
    {
        $command = new TestWebexRoomsCommand([
            'https://webex.test/v1/rooms?max=1000' => new Response(200, [], json_encode(['items' => []])),
        ]);
        $command->setLaravel($this->container);
        $tester = new CommandTester($command);

        $exitCode = $tester->execute(['name' => 'missing']);

        $this->assertSame(WebexRoomsCommand::FAILURE, $exitCode);
        $this->assertStringContainsString('No Webex rooms found.', $tester->getDisplay());
    }
}

class TestWebexRoomsCommand extends WebexRoomsCommand
{
    /** @var list<string> */
    public array $sentTokens = [];

    /**
     * @param  array<string, ResponseInterface>  $responses
     */
    public function __construct(private array $responses)
    {
        parent::__construct();
    }

    protected function sendRequest(string $token, string $url): ResponseInterface
    {
        $this->sentTokens[] = $token;

        return $this->responses[$url];
    }
}
