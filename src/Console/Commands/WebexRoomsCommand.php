<?php

namespace Fabamb\LaravelWebex\Console\Commands;

use Fabamb\LaravelWebex\WebexChannel;
use GuzzleHttp\Client;
use Illuminate\Console\Command;
use Psr\Http\Message\ResponseInterface;

class WebexRoomsCommand extends Command
{
    protected $signature = 'webex:rooms
        {name? : Case-insensitive part of the room title to search for}
        {--token= : Webex access token override}';

    protected $description = 'List the Webex rooms visible to the token, optionally filtered by title';

    public function handle(): int
    {
        $tokenOptionWasProvided = $this->input->hasParameterOption('--token');
        $token = $this->option('token');

        if ($tokenOptionWasProvided && (! is_string($token) || $token === '')) {
            $token = $this->secret('Webex access token');
        }

        if (! $tokenOptionWasProvided) {
            $token ??= $this->configuration('services.webex.token');
        }

        if (! is_string($token) || $token === '') {
            $this->error('Webex notification token is not configured.');

            return self::FAILURE;
        }

        // The rooms endpoint lives next to the configured messages endpoint.
        $url = dirname(rtrim((string) ($this->configuration('services.webex.url') ?? WebexChannel::DEFAULT_URL), '/')).'/rooms?max=1000';
        $name = mb_strtolower((string) $this->argument('name'));
        $rows = [];

        try {
            while ($url !== null) {
                $response = $this->sendRequest($token, $url);

                if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                    $this->error('Webex returned HTTP '.$response->getStatusCode().'.');

                    return self::FAILURE;
                }

                foreach (json_decode((string) $response->getBody(), true)['items'] ?? [] as $room) {
                    if ($name === '' || str_contains(mb_strtolower($room['title'] ?? ''), $name)) {
                        $rows[] = [$room['title'] ?? '', $room['type'] ?? '', $room['id']];
                    }
                }

                $url = preg_match('/<([^>]+)>;\s*rel="next"/', $response->getHeaderLine('Link'), $matches) ? $matches[1] : null;
            }
        } catch (\Throwable $exception) {
            $this->error('Webex request failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($rows === []) {
            $this->warn('No Webex rooms found.');

            return self::FAILURE;
        }

        $this->table(['Title', 'Type', 'Room ID'], $rows);

        return self::SUCCESS;
    }

    protected function sendRequest(string $token, string $url): ResponseInterface
    {
        return (new Client([
            'connect_timeout' => 5,
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Accept' => 'application/json',
            ],
        ]))->get($url);
    }

    protected function configuration(string $key): mixed
    {
        return $this->laravel->make('config')->get($key);
    }
}
