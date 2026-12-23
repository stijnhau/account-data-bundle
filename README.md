# Account data bundle

GDPR account data for Symfony apps with Doctrine:

- **Export** (right of access, data portability): everything you hold about a user as one JSON download, built from the Doctrine mapping, so a new column is in it without anyone adding it.
- **Erasure** (right to be forgotten): strips the personal data and keeps the row, so conversations and results other users have still work. At once, or after a grace period in which the user can change their mind.
- **A check** that fails when an entity refers to the user and nobody decided what should happen to it.

It has no pages, routes or texts: those stay yours.

## Installation

```sh
composer require stijnhau/account-data-bundle
```

Without Symfony Flex, add `Stijnhau\AccountDataBundle\StijnhauAccountDataBundle::class => ['all' => true]` to `config/bundles.php`.

Requires PHP 8.4+, Symfony 8.1+ and Doctrine ORM 3.8+.

## Configuration

```yaml
# config/packages/stijnhau_account_data.yaml
stijnhau_account_data:
    user_class: App\Entity\User          # implements AccountDataUserInterface: getId()
    eraser: App\Account\PlayerEraser     # leave it out to use only the export
    grace_period: 14 days                # null (the default) erases straight away
    filename: my-app-data                # downloads as my-app-data-2026-01-31.json
    limiter: data_export                 # a framework.rate_limiter, null (the default) for no limit
    data:
        App\Entity\User:
            hidden: [password, totpSecret]

        App\Entity\Message:
            name: messages               # in the export; "message" if left out
            export: [sender, recipient]  # a row is the user's own through either of these
            not_exported:
                removedBy: staff record  # the reason is for whoever reads this next
            hidden: [removedBy, spamScore]

        App\Entity\Block:
            export: [blocker]
            erase: [blocker, blocked]    # rows deleted with the account
            not_exported:
                blocked: who blocked them is the other user's business
```

A row that only mentions a user isn't always theirs to see, so every relation to the user is under `export`, or under `not_exported` with a reason. `hidden` holds the fields and relations that never leave: credentials, staff notes.

### Check it

```sh
bin/console stijnhau:account-data:check
```

lists every relation with what happens to it, and fails when one is undecided or misspelled. In your test suite, so a new entity can't be forgotten:

```php
self::assertSame([], self::getContainer()->get(DataMap::class)->problems());
```

## The export

```php
#[Route('/settings/export', methods: ['POST'])]
public function export(#[CurrentUser] User $user, AccountDataDownload $download): Response
{
    try {
        return $download->response($user);
    } catch (TooManyExportsException) {
        // over the limiter: show your own message
    }
}
```

`AccountDataExporter::export()` gives the same as an array. Related rows are given by id.

Two interfaces change what is in it. Services that implement them are picked up by autoconfiguration:

- `AccountDataProviderInterface` adds data the mapping doesn't have, or that you want to write out by hand.
- `RowFilterInterface` changes one row at a time, for what is only sometimes secret. **Look for this in your own app**: a whole row can hold what your pages hide, such as the cards still in the deck.

## Erasure

Extend `AccountEraser` with what erasing means in your app:

```php
/** @extends AccountEraser<User> */
final class PlayerEraser extends AccountEraser
{
    public function __construct(private readonly Avatars $avatars)
    {
    }

    public function erase(Erasure $erasure): void
    {
        $user = $erasure->user;
        $avatar = $user->getAvatarFilename();
        $user->anonymize();

        // A rollback couldn't bring the file back.
        $erasure->afterCommit(fn () => $this->avatars->deleteFile($avatar));
    }
}
```

It runs in a transaction with the user's row locked; the rows under `erase` are deleted right after it. The class has three more methods to override: `prepare()` (before the transaction; throw to refuse), `lock()` (locks to take before the user's own) and `requested()` (the grace period has started: send the email).

Then use `AccountDeletion`:

| | |
|---|---|
| `request($user)` | The user asked for it: starts the grace period, or erases at once without one. |
| `cancel($user)` | They changed their mind. False when it was too late. |
| `scheduledFor($user)` | When it will be erased, or null. |
| `erase($user)` | Erases now, grace period or not. |
| `eraseDue()` | Erases every account whose grace period is over. One that fails is logged and tried again next time. |

### With a grace period

The user implements `GracePeriodUserInterface`; `GracePeriodTrait` has its columns (`deletedAt`, `anonymizedAt`) and methods. Make a migration after adding it. The two property names are used in a query, so keep them if you write your own.

Run `eraseDue()` daily, with Symfony Scheduler for instance:

```php
RecurringMessage::every('1 day', new EraseDueAccounts())
```

During the grace period the user has to be able to sign in to cancel. What else they can do, and what your user checker does with `isAnonymized()` accounts, is up to your app.

## What it doesn't do

It doesn't know about data outside the database: log files, backups, a payment provider, a mailing list. Add those with a provider and `afterCommit()`, or handle them by hand. And it's a tool, not legal advice.

## License

MIT
