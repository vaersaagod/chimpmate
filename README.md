# ChimpMate

Sign me up, mate!

ChimpMate signs people up for Mailchimp audiences from a Craft site. It's configured in a config file only: there's no control panel section and no settings page.

It replaces [Mailchimp Subscribe](https://github.com/aelvan/mailchimp-subscribe-craft).

## Requirements

There's a major version for each Craft version, with the same features:

| Craft | ChimpMate | PHP | Branch |
|---|---|---|---|
| 5.6+ | 3.x | 8.2+ | `main` |
| 4.x | 2.x | 8.0.2+ | `craft4` |
| 3.7.29+ | 1.x | 8.0+ | `craft3` |

---

## Price, license and support

The plugin is released under the Craft license and could be subject to license fees. Parts of it come from Mailchimp Subscribe by André Elvan, under the MIT license (see `LICENSE.md`).
It's made for Værsågod and friends, and no support is given. Submitted issues are resolved if it scratches an itch.

## Installation

1. Install with composer via `composer require vaersaagod/chimpmate:^1.0` from your project directory.
2. Install the plugin in the Craft Control Panel under Settings → Plugins, or from the command line via `./craft plugin/install chimpmate`.
3. Add `config/chimpmate.php` (see below), and set the environment variables it reads.

## Configuration

```php
<?php

use craft\helpers\App;

return [
    'apiKey' => App::env('MAILCHIMP_API_KEY'),
    'audienceId' => App::env('MAILCHIMP_AUDIENCE_ID'),
    'doubleOptIn' => true,
];
```

| Setting | Default | |
|---|---|---|
| `apiKey` | `null` | The Mailchimp API key, data center suffix included (`...-us17`) |
| `audienceId` | `null` | The audience to use when none is given |
| `doubleOptIn` | `true` | Whether subscribers have to confirm by email |

All three can be environment variable references, like `'$MAILCHIMP_API_KEY'`. A `doubleOptIn` variable that's set but empty means no.

## A newsletter form

```twig
{% set response = chimpMate ?? null %}

<form method="post">
    {{ csrfInput() }}
    {{ actionInput('chimpmate/audience/subscribe') }}

    <input type="email" name="email" value="{{ response and not response.success ? response.values.email }}">
    <button type="submit">Subscribe</button>

    {% if response %}
        <p>{{ response.message }}</p>
    {% endif %}
</form>
```

| Param | |
|---|---|
| `email` | Required |
| `audienceId` | The default audience when left out |
| `language` | The member's language, like `no` |
| `merge_fields[TAG]` | Merge fields, like `merge_fields[FNAME]` |
| `tags[]` | Names of tags to add |

The page renders again, with the response in a `chimpMate` variable. A request with an `Accept: application/json` header gets the same as JSON:

| | |
|---|---|
| `success` | Whether it went through |
| `message` | A message for the visitor |
| `errorCode` | `200` when it went through. `'1000'`: invalid email address. `'2000'`: missing or invalid API key or audience ID. `'9999'`: no usable answer from Mailchimp. Anything else is the HTTP status Mailchimp answered with |
| `values` | What was submitted, like `values.email` |
| `action` | `subscribe` or `unsubscribe` |
| `response` | Mailchimp's response. In Twig and PHP only, not in the JSON |

## Twig

```twig
{# Interest groups, each with a `title`, a `type` and `interests` (each with an `id` and a `name`) #}
{% set groups = craft.chimpMate.getInterestGroups(audienceId) %}

{# A member, or null #}
{% set isSubscribed = (craft.chimpMate.getMemberByEmail(email, audienceId).status ?? null) == 'subscribed' %}
```

The audience ID can be left out for the default audience. Both ask Mailchimp every time (one request per interest group, plus one), so cache what you can.

## PHP

```php
use vaersaagod\chimpmate\ChimpMate;

$audience = ChimpMate::getInstance()->getAudience();

$response = $audience->subscribe($email, $audienceId, [
    'language' => 'en',
    'merge_fields' => ['FNAME' => 'Ola'],
    'interests' => ['Regions' => ['a1b2c3']],
    'tags' => ['Webinar participant'],
]);

$response = $audience->unsubscribe($email, $audienceId);
$member = $audience->getMemberByEmail($email, $audienceId);
$groups = $audience->getInterestGroups($audienceId);
```

An empty audience ID means the default audience. None of these throw when Mailchimp says no or can't be reached: the error is logged, and `$response->success` is `false`, or the return value is `null`.

- **Tags are added.** The member keeps the ones they have.
- **Interests** are IDs, keyed by the interest group's title. In the groups given, every other interest is switched off. Other groups aren't touched.
- **With double opt-in**, a new or unsubscribed member is pending until they confirm. A member who's subscribed already stays subscribed.

## Moving over from Mailchimp Subscribe

In development:

1. Uninstall Mailchimp Subscribe (`php craft plugin/uninstall mailchimp-subscribe`), then remove it: `composer remove aelvan/mailchimp-subscribe`.
2. `composer require vaersaagod/chimpmate:^1.0`, then `php craft plugin/install chimpmate`.
3. Rename `config/mailchimp-subscribe.php` to `config/chimpmate.php`. The settings have the same names. The old `listId` setting is gone, use `audienceId`.
4. Replace these in templates, modules and JavaScript:

| Mailchimp Subscribe | ChimpMate |
|---|---|
| `mailchimp-subscribe/audience/subscribe` | `chimpmate/audience/subscribe` |
| `mailchimpSubscribe` (the response variable) | `chimpMate` |
| `craft.mailchimpSubscribe` | `craft.chimpMate` |
| `getPlugin('mailchimp-subscribe')->mailchimpSubscribe` | `ChimpMate::getInstance()?->getAudience()` (`null` if the plugin isn't installed) |
| `aelvan\mailchimpsubscribe\MailchimpSubscribe` | `vaersaagod\chimpmate\ChimpMate` |
| The `lid` param | `audienceId` |
| The `mcvars[...]` param | `merge_fields[...]` |

5. Commit the config file, `composer.json`, `composer.lock`, the project config and the code changes together.

What works differently:

- Tags are added to the ones a member has. Mailchimp Subscribe replaced them, so code that merged in the existing tags with `getMemberTagsByEmail()` doesn't have to anymore, and that method is gone.
- With double opt-in, a member who's subscribed already stays subscribed when they sign up again. Mailchimp Subscribe set them to pending until they confirmed.
- Email addresses are checked with Yii's validator instead of a custom one. As before, the domain has to exist.

What's left out:

- The `unsubscribe`, `delete`, `get-member-by-email`, `get-audience-by-id`, `check-if-subscribed` and `check-if-in-list` actions, and the `list` controller. Unsubscribing and looking up members is done from PHP or Twig.
- The `redirect` param.
- Deleting members, getting audiences, marketing permissions and the events.
- The `vip` and `email_type` options. The email type is always `html`. Mailchimp Subscribe's form action took away a member's VIP status when they subscribed again, ChimpMate never touches it.
- `interests` from the form. They're PHP only.
- Settings per site.
