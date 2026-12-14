<?php

namespace Fabamb\LaravelWebex;

use Fabamb\LaravelWebex\Exceptions\CouldNotSendNotification;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\RequestOptions;
use Illuminate\Notifications\Notification;
use Psr\Http\Message\ResponseInterface;

class WebexChannel
{
    /**
     * Webex messages endpoint used when services.webex.url is not configured.
     */
    public const DEFAULT_URL = 'https://webexapis.com/v1/messages';

    /**
     * The HTTP client instance.
     */
    protected HttpClient $http;

    /**
     * Webex HTTP API URL.
     */
    protected string $url;

    /**
     * The sender's Webex Access Token.
     */
    protected string $token;

    public function __construct(HttpClient $http, string $url, string $token)
    {
        $this->http = $http;
        $this->url = $url;
        $this->token = $token;
    }

    /**
     * Send the given notification.
     *
     * @return ResponseInterface|void
     *
     * @throws Exceptions\CouldNotCreateNotification at least one of {@see WebexMessage} instance
     *                                               properties is missing or invalid
     * @throws CouldNotSendNotification the Webex service configuration is missing,
     *                                  the Webex API can't be reached or responds
     *                                  with a client/server error
     */
    public function send(mixed $notifiable, Notification $notification)
    {
        if (empty($this->url) || empty($this->token)) {
            throw CouldNotSendNotification::missingConfiguration();
        }

        /** @var WebexMessage $message */
        $message = $notification->toWebex($notifiable);

        if (! isset($message->toPersonEmail) && ! isset($message->toPersonId) &&
            ! isset($message->roomId)) {
            $recipient = $notifiable->routeNotificationFor('webex', $notification)
                ?? $this->configuredRecipient();

            if ($recipient === null) {
                return;
            }

            $message->to($recipient);
        }

        $options = function (WebexMessage $message) {
            $arr = [
                RequestOptions::HEADERS => ['Authorization' => 'Bearer '.$this->token],
            ];
            isset($message->files) ?
                $arr[RequestOptions::MULTIPART] = $message->toArray() :
                $arr[RequestOptions::JSON] = $message->jsonSerialize();

            return $arr;
        };

        try {
            $response = $this->http->request('POST', $this->url, $options($message));
        } catch (ClientException $exception) {
            throw CouldNotSendNotification::webexRespondedWithClientError($exception);
        } catch (ServerException $exception) {
            throw CouldNotSendNotification::webexRespondedWithServerError($exception);
        } catch (GuzzleException $exception) {
            throw CouldNotSendNotification::communicationError($exception);
        }

        return $response;
    }

    private function configuredRecipient(): ?string
    {
        $roomId = config('services.webex.room_id');
        $email = config('services.webex.to_person_email');

        if ($roomId !== null && $email !== null) {
            throw CouldNotSendNotification::ambiguousRecipientConfiguration();
        }

        return $roomId ?? $email;
    }
}
