# depage-notifications

**A notification queue with several delivery methods.**

depage-notifications stores the messages an application wants to show a user —
a form was submitted, a task finished, a comment arrived — and hands them to
whichever delivery methods are configured. A notification is deleted once every
method has delivered it.

## Features

- **A notification is an entity.** It extends
  [depage/entity](https://github.com/depage/depage-entity), so its fields are
  declared once and it knows how to save itself.
- **Several delivery methods.** A notification lists the methods that owe it a
  delivery, as `,mail,`. `delivered()` removes one and deletes the notification
  when the list is empty.
- **Lookup by sid, by tag, by delivery, by condition.** Everything a page needs
  to show the notifications of a user.
- **A tag to address a group.** `depage.%` matches every notification of the
  application, so a method can take what it cares about.
- **Options.** `setOptions()` carries whatever the delivery method needs — an
  icon, a severity, a link.
- **Mail delivery.** `MailDelivery` queues the mail as a
  [depage/tasks](https://github.com/depage/depage-tasks) subtask, so sending
  does not slow the request down.
- **The schema is created by `updateSchema()`.**

## Requirements

- **PHP >= 8.3**
- [depage/db](https://github.com/depage/depage-db) and
  [depage/entity](https://github.com/depage/depage-entity)
- a MySQL/MariaDB server

The tables have foreign keys on the session and the user of
[depage/auth](https://github.com/depage/depage-auth), so both schemas have to
use the same prefix.

`depage/mail`, `depage/intl`, `depage/tasks` and `depage/auth` are suggested,
because only `MailDelivery` needs them.

## Installation

```sh
composer require depage/notifications
```

## Usage

Create and save a notification:

```php
use Depage\Db\Pdo;
use Depage\Notifications\Notification;

$pdo = new Pdo('mysql:host=localhost;dbname=depage', 'user', 'password', ['prefix' => 'dp_']);

Notification::updateSchema($pdo);

$notification = Notification::create($pdo);
$notification->title = 'Your form was submitted';
$notification->message = 'Thank you!';
$notification->tag = 'depage.form';
$notification->setOptions(['icon' => 'info']);
$notification->setDelivery(['mail']);
$notification->save();
```

Read the notifications of a user:

```php
// every load* returns an array of Notification
$notifications = Notification::loadBySid($pdo, $sid);
$notifications = Notification::loadByTag($pdo, 'depage.%');
$notifications = Notification::loadByDelivery($pdo, 'mail', 10);
$notifications = Notification::loadById($pdo, $id);

foreach ($notifications as $notification) {
    echo $notification->title;
    echo $notification->message;
    print_r($notification->getOptions());
    print_r($notification->getDelivery());
}
```

Mark a delivery as done. The notification is deleted when no method is left:

```php
$notification->delivered('mail');
```

Deliver by mail, as a background task:

```php
use Depage\Notifications\MailDelivery;

$delivery = new MailDelivery($pdo, 'notifications@example.com');
$delivery->addDeliveryTask();
$delivery->deliver();
```

## Development

```sh
make test       # run the PHPUnit test suite (needs a MySQL/MariaDB server)
make cs         # check the code style
make compat     # check the PHP version compatibility
make doc        # generate the API documentation
```

## License (dual)

- GPL-2.0: <https://www.gnu.org/licenses/gpl-2.0.html>
- MIT: <https://opensource.org/licenses/MIT>