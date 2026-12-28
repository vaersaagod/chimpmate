<?php

namespace vaersaagod\chimpmate\services;

use Craft;
use craft\base\Component;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use Throwable;
use vaersaagod\chimpmate\ChimpMate;
use vaersaagod\chimpmate\models\SubscribeResponse;
use yii\base\Exception;
use yii\validators\EmailValidator;

/**
 * Talks to Mailchimp's Marketing API about an audience and its members.
 *
 * Nothing here throws when Mailchimp says no or can't be reached: it's logged, and the return value tells.
 *
 * @author    Værsågod
 * @package   ChimpMate
 * @since     1.0.0
 */
class Audience extends Component
{
    // Public Methods
    // =========================================================================

    /**
     * Subscribes an email address to an audience, or updates the member if it's there already.
     *
     * With double opt-in, the member is pending until they confirm. Someone who's subscribed already stays
     * subscribed: they've confirmed before, and anyone can submit someone else's address.
     *
     * The options, all optional:
     *
     * - `language`: the member's language, like `en`
     * - `merge_fields`: values keyed by merge tag, like `['FNAME' => 'Ola']`
     * - `interests`: interest IDs keyed by interest group title. In the groups given, every other interest is
     *   switched off. Groups left out aren't touched
     * - `tags`: tag names to add. The member keeps the tags they have
     *
     * Any other options are ignored.
     *
     * @param string $email
     * @param string|null $audienceId The default audience when empty
     * @param array $opts
     * @return SubscribeResponse
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function subscribe(string $email, ?string $audienceId = null, array $opts = []): SubscribeResponse
    {
        $audienceId = $this->_resolveAudienceId($audienceId);
        $response = new SubscribeResponse([
            'action' => 'subscribe',
            'values' => ['email' => $email] + $opts,
        ]);

        if (!$this->_validate($response, $email, $audienceId)) {
            return $response;
        }

        $doubleOptIn = ChimpMate::getInstance()->getSettings()->getDoubleOptIn();
        $status = $doubleOptIn ? 'pending' : 'subscribed';

        $data = [
            'email_address' => $email,
            'email_type' => 'html',
            'status_if_new' => $status,
        ];

        if (!empty($opts['language'])) {
            $data['language'] = $opts['language'];
        }

        if (!empty($opts['merge_fields']) && is_array($opts['merge_fields'])) {
            $data['merge_fields'] = $opts['merge_fields'];
        }

        if (!empty($opts['interests']) && is_array($opts['interests'])) {
            $interests = $this->_prepareInterests($audienceId, $opts['interests']);

            if ($interests !== []) {
                $data['interests'] = $interests;
            }
        }

        try {
            // Without a `status`, an existing member keeps the one they have
            if (!$doubleOptIn || !$this->_isSubscribed($audienceId, $email)) {
                $data['status'] = $status;
            }

            $member = $this->_request('PUT', $this->_getMemberPath($audienceId, $email), [
                RequestOptions::JSON => $data,
            ]);
        } catch (Throwable $e) {
            return $this->_fail($response, $e);
        }

        if (isset($opts['tags']) && is_array($opts['tags'])) {
            $this->_addTags($audienceId, $email, $opts['tags']);
        }

        return $this->_succeed($response, $member, Craft::t('chimpmate', 'Subscribed successfully'));
    }

    /**
     * Unsubscribes an email address from an audience. The member stays in the audience, as unsubscribed.
     *
     * @param string $email
     * @param string|null $audienceId The default audience when empty
     * @return SubscribeResponse
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function unsubscribe(string $email, ?string $audienceId = null): SubscribeResponse
    {
        $audienceId = $this->_resolveAudienceId($audienceId);
        $response = new SubscribeResponse([
            'action' => 'unsubscribe',
            'values' => ['email' => $email],
        ]);

        if (!$this->_validate($response, $email, $audienceId)) {
            return $response;
        }

        try {
            $member = $this->_request('PATCH', $this->_getMemberPath($audienceId, $email), [
                RequestOptions::JSON => ['status' => 'unsubscribed'],
            ]);
        } catch (Throwable $e) {
            return $this->_fail($response, $e);
        }

        return $this->_succeed($response, $member, Craft::t('chimpmate', 'Unsubscribed successfully'));
    }

    /**
     * Returns a member of an audience, as Mailchimp describes it. `status` says whether they're subscribed.
     *
     * @param string $email
     * @param string|null $audienceId The default audience when empty
     * @return object|null `null` if there's no such member, or Mailchimp couldn't say
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getMemberByEmail(string $email, ?string $audienceId = null): ?object
    {
        $audienceId = $this->_resolveAudienceId($audienceId);

        if (!$this->_isConfigured($audienceId) || !$this->_isEmail($email)) {
            return null;
        }

        return $this->_get($this->_getMemberPath($audienceId, $email));
    }

    /**
     * Returns an audience's interest groups, each with its `title`, `type` (`checkboxes`, `dropdown`, `radio` or
     * `hidden`) and `interests` (each with an `id` and a `name`).
     *
     * That's one request for the groups and one for each of them, and nothing is cached here.
     *
     * @param string|null $audienceId The default audience when empty
     * @return array[]|null `null` if Mailchimp couldn't say
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getInterestGroups(?string $audienceId = null): ?array
    {
        $audienceId = $this->_resolveAudienceId($audienceId);

        if (!$this->_isConfigured($audienceId)) {
            return null;
        }

        $path = "lists/$audienceId/interest-categories";
        $categories = $this->_get($path, ['count' => 100])->categories ?? null;

        if ($categories === null) {
            return null;
        }

        $groups = [];

        foreach ($categories as $category) {
            $interests = $this->_get("$path/$category->id/interests", ['count' => 100])->interests ?? null;

            if ($interests === null) {
                return null;
            }

            $groups[] = [
                'title' => $category->title,
                'type' => $category->type,
                'interests' => array_map(static fn(object $interest) => [
                    'id' => $interest->id,
                    'name' => $interest->name,
                ], $interests),
            ];
        }

        return $groups;
    }

    // Private Methods
    // =========================================================================

    /**
     * Returns the audience ID to use: the one given, or the default.
     *
     * @param string|null $audienceId
     * @return string
     */
    private function _resolveAudienceId(?string $audienceId): string
    {
        return trim((string)$audienceId) ?: ChimpMate::getInstance()->getSettings()->getAudienceId();
    }

    /**
     * Returns whether there's an API key and an audience ID that look right, and logs it if not. The audience ID
     * can come from a form and goes into the request's path, so it can't be just anything.
     *
     * @param string $audienceId
     * @return bool
     */
    private function _isConfigured(string $audienceId): bool
    {
        if ($this->_getDataCenter() !== null && preg_match('/^[a-z0-9]+$/iD', $audienceId)) {
            return true;
        }

        Craft::error('The Mailchimp API key or audience ID is missing or invalid.', __METHOD__);

        return false;
    }

    /**
     * Returns whether an email address is valid, and its domain exists.
     *
     * @param string $email
     * @return bool
     */
    private function _isEmail(string $email): bool
    {
        return (new EmailValidator(['checkDNS' => true]))->validate($email);
    }

    /**
     * Checks the email address and the config, and puts what's wrong in the response.
     *
     * @param SubscribeResponse $response
     * @param string $email
     * @param string $audienceId
     * @return bool
     */
    private function _validate(SubscribeResponse $response, string $email, string $audienceId): bool
    {
        if (!$this->_isEmail($email)) {
            $response->errorCode = SubscribeResponse::ERROR_INVALID_EMAIL;
            $response->message = Craft::t('chimpmate', 'Invalid email');

            return false;
        }

        if (!$this->_isConfigured($audienceId)) {
            $response->errorCode = SubscribeResponse::ERROR_INVALID_CONFIG;
            $response->message = Craft::t('chimpmate', 'The Mailchimp API key or audience ID is missing or invalid.');

            return false;
        }

        return true;
    }

    /**
     * Fills in a response for something that went through.
     *
     * @param SubscribeResponse $response
     * @param object $member
     * @param string $message
     * @return SubscribeResponse
     */
    private function _succeed(SubscribeResponse $response, object $member, string $message): SubscribeResponse
    {
        $response->success = true;
        $response->errorCode = 200;
        $response->message = $message;
        $response->response = $member;

        return $response;
    }

    /**
     * Logs an error, and fills in the response for it. The message is the title of Mailchimp's error, if it's one of
     * Mailchimp's.
     *
     * @param SubscribeResponse $response
     * @param Throwable $e
     * @return SubscribeResponse
     */
    private function _fail(SubscribeResponse $response, Throwable $e): SubscribeResponse
    {
        $this->_logError("Couldn't $response->action", $e);

        $error = $this->_getMailchimpError($e);

        $response->errorCode = $error->status ?? SubscribeResponse::ERROR_UNKNOWN;
        $response->message = Craft::t('chimpmate', $error->title ?? 'Something went wrong. Try again later.');
        $response->response = $error;

        return $response;
    }

    /**
     * Turns interest IDs keyed by group title into what Mailchimp takes: every interest in those groups, on or off.
     *
     * @param string $audienceId
     * @param array $interests
     * @return array<string,bool>
     */
    private function _prepareInterests(string $audienceId, array $interests): array
    {
        $prepared = [];

        foreach ($this->getInterestGroups($audienceId) ?? [] as $group) {
            if (isset($interests[$group['title']])) {
                foreach ($group['interests'] as $interest) {
                    $prepared[$interest['id']] = false;
                }
            }
        }

        foreach ($interests as $interestIds) {
            // A group with nothing selected can be an empty string, from a hidden input
            if (is_array($interestIds)) {
                foreach (array_filter($interestIds, 'is_string') as $interestId) {
                    $prepared[$interestId] = true;
                }
            }
        }

        return $prepared;
    }

    /**
     * Returns whether an email address is subscribed to an audience.
     *
     * @param string $audienceId
     * @param string $email
     * @return bool
     * @throws Exception if the response isn't JSON
     * @throws GuzzleException if Mailchimp couldn't say. That's not a no: a subscribed member would be set to pending
     */
    private function _isSubscribed(string $audienceId, string $email): bool
    {
        try {
            $member = $this->_request('GET', $this->_getMemberPath($audienceId, $email), [
                RequestOptions::QUERY => ['fields' => 'status'],
            ]);
        } catch (RequestException $e) {
            if ($e->getCode() === 404) {
                return false;
            }

            throw $e;
        }

        return ($member->status ?? null) === 'subscribed';
    }

    /**
     * Adds tags to a member. The member is subscribed by now, so an error is only logged.
     *
     * @param string $audienceId
     * @param string $email
     * @param string[] $tags
     */
    private function _addTags(string $audienceId, string $email, array $tags): void
    {
        $data = [];

        foreach (array_filter($tags) as $tag) {
            $data[] = ['name' => $tag, 'status' => 'active'];
        }

        if ($data === []) {
            return;
        }

        try {
            $this->_request('POST', $this->_getMemberPath($audienceId, $email) . '/tags', [
                RequestOptions::JSON => ['tags' => $data],
            ]);
        } catch (Throwable $e) {
            $this->_logError("Couldn't add tags", $e);
        }
    }

    /**
     * Returns the path of a member, which Mailchimp identifies by a hash of the lowercase email address.
     *
     * @param string $audienceId
     * @param string $email
     * @return string
     */
    private function _getMemberPath(string $audienceId, string $email): string
    {
        return "lists/$audienceId/members/" . md5(strtolower($email));
    }

    /**
     * Returns the data center the API key belongs to: what's after the hyphen.
     *
     * @return string|null `null` if the API key is missing or doesn't look like one
     */
    private function _getDataCenter(): ?string
    {
        $apiKey = ChimpMate::getInstance()->getSettings()->getApiKey();

        return preg_match('/^[^-]+-([a-z]+\d+)$/D', $apiKey, $matches) ? $matches[1] : null;
    }

    /**
     * Gets something from Mailchimp. An error is logged, unless it's that there's no such thing.
     *
     * @param string $path
     * @param array $query
     * @return object|null
     */
    private function _get(string $path, array $query = []): ?object
    {
        try {
            return $this->_request('GET', $path, [RequestOptions::QUERY => $query]);
        } catch (Throwable $e) {
            if ($e->getCode() !== 404) {
                $this->_logError("Couldn't get $path", $e);
            }

            return null;
        }
    }

    /**
     * Sends a request to Mailchimp.
     *
     * @param string $method
     * @param string $path
     * @param array $options
     * @return object The decoded response. Empty if there's nothing in it
     * @throws Exception if the response isn't JSON
     * @throws GuzzleException if Mailchimp answers with an error, or can't be reached
     */
    private function _request(string $method, string $path, array $options = []): object
    {
        $client = Craft::createGuzzleClient([
            'base_uri' => "https://{$this->_getDataCenter()}.api.mailchimp.com/3.0/",
            RequestOptions::AUTH => ['chimpmate', ChimpMate::getInstance()->getSettings()->getApiKey()],
            RequestOptions::CONNECT_TIMEOUT => 5,
            RequestOptions::TIMEOUT => 15,
        ]);

        $body = (string)$client->request($method, $path, $options)->getBody();

        if ($body === '') {
            return (object)[];
        }

        $decoded = json_decode($body);

        if (!is_object($decoded)) {
            throw new Exception("Mailchimp's response isn't JSON.");
        }

        return $decoded;
    }

    /**
     * Returns the error Mailchimp answered with, with its `status`, `title` and `detail`.
     *
     * @param Throwable $e
     * @return object|null `null` if it isn't one of Mailchimp's
     */
    private function _getMailchimpError(Throwable $e): ?object
    {
        if (!$e instanceof RequestException || $e->getResponse() === null) {
            return null;
        }

        $error = json_decode((string)$e->getResponse()->getBody());

        return isset($error->status, $error->title) ? $error : null;
    }

    /**
     * Logs an error, with Mailchimp's reasons if it gave any.
     *
     * @param string $what
     * @param Throwable $e
     */
    private function _logError(string $what, Throwable $e): void
    {
        $error = $this->_getMailchimpError($e);

        if ($error === null) {
            Craft::error("$what: {$e->getMessage()}", __METHOD__);

            return;
        }

        $reason = "$error->title ($error->status). " . ($error->detail ?? '');

        if (!empty($error->errors)) {
            $reason .= ' ' . json_encode($error->errors);
        }

        Craft::error("$what: $reason", __METHOD__);
    }
}
