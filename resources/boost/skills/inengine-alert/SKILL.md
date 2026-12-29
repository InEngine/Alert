---
name: inengine-alert
description: "Use when sending in-app alerts with inengine/alert, adding an alert type, showing or styling the bell, building a page with all alerts, or finding out why an alert or the bell does not appear."
---

# Alerts

## Set it up in a host

1. Create the table with `php artisan make:notifications-table`. When users have UUID ids, as in `inengine/user`, change `morphs('notifiable')` to `uuidMorphs('notifiable')` before you migrate.
2. Add `InEngine\Alert\Traits\HasAlerts` to the user model of the host. It includes `Notifiable`.
3. Set the model in `config/alert.php`. `search_property` is the column by which `alert:send` finds people:

```php
'model' => [
    'FQN' => \App\Models\User::class,
    'search_property' => 'email',
],
```

## Send

```php
use Illuminate\Support\Facades\Notification;
use InEngine\Alert\Alerts\Important;

Notification::send($users, new Important(
    title: 'Grades are out',
    body: 'Your grades for the autumn term are ready.',
    link: route('grades.index'),
    linkText: 'See grades',
));
```

The alerts go to the database only, never by email. For a type chosen by a person use `Alert::createAlertByTypeClassName('Important', $title, $body)` of the facade. Check the name against `Alert::getAlertTypesClassNames()` first: an unknown one ends in an error.

## Add a type

```php
namespace App\Alerts;

use InEngine\Alert\Alerts\AbstractAlert;

final class GradesReady extends AbstractAlert {}
```

```php
// config/alert.php
'Alerts' => [
    // keep the types that are there
    \App\Alerts\GradesReady::class => ['icon' => '', 'css' => ''],
],
```

A type that is not in this list is saved, but neither the bell nor `alerts()` shows it.

## Bell

```blade
@auth
    <livewire:alert-bell />
@endauth
```

It loads its count every two minutes and lists the five newest unread alerts. Style it with the CSS variables from the README, such as `--alert-accent`. "View all alerts" leads to `alert.view_all_alerts_route`, or to the route `alerts.index`. The host writes that page:

```php
$alerts = $request->user()->notifications()
    ->whereIn('type', \InEngine\Alert\Facades\Alert::getAlertTypes())
    ->paginate(20);
```

`alerts()` holds only unread ones, so it is not enough for a list of all. Title and text are in `$alert->data`.

## Nothing shows

- The bell component is missing: `alert.model.FQN` is not a class with `alerts()`, or the module is disabled.
- The count stays 0: the type is not in `alert.Alerts`, or the alert went to another model class than the one that is signed in.
