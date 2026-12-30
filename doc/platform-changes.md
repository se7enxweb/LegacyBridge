# How Exponential's caches follow changes made through the Platform

Exponential keeps caches of its own: pages, template blocks, the rights of the users, content classes, languages,
URL wildcards. The bridge brings them and Exponential's search index up to date after a change made through the
Platform's API, whether the change comes from a controller, the administration interface, REST or a console command.

## What happens

1. A slot for the signals of the Platform notes what a change concerns. Each content is noted once.
2. After the outermost transaction is committed, the bridge clears the noted entries in Exponential, rights first,
   and then updates the search index. After a rollback the notes are dropped.
3. The Platform's HTTP cache is cleared afterwards, because its pages may be built from Exponential's caches.

The change itself is saved by then and does not fail. If another process is writing to the database at the same moment,
the bridge tries again for up to ten seconds. After that, and after any other error, it writes a line to the log with
the ids of the content concerned and the command that repairs it, and tries once more at the end of the request, command
or message. If that fails too, the log has a second line; run the command then.

## Users and rights

A change to one user (created, changed, disabled, deleted, added to a group or taken out of it) renews the rights of this
user only. A change to a role, a policy or a user group concerns everyone in it: the rights of all users and all cached
pages are cleared.

After you moved a user to another group, clear all caches of Exponential with the command below.

### OPcache

Exponential keeps the rights of a user in a PHP file. The web server may go on using the copy OPcache has compiled from
an earlier file, until OPcache looks at the file again. After a change that concerns everyone, the bridge therefore lets
no such file count for `opcache.revalidate_freq` seconds and two more, 62 at most; Exponential reads the rights from the
database meanwhile.

The bridge can only read the setting of the PHP process that makes the change. If a command makes the change and the web
server looks at files more rarely than the command line's setting says, the web server can use earlier rights after that
time. Compare the two values; `php -i` shows the one of the command line, `phpinfo()` in the browser the one of the web
server:

| Web server | What to do |
|---|---|
| `opcache.validate_timestamps=1`, `opcache.revalidate_freq` up to 60 | Set the same `opcache.revalidate_freq` in the `php.ini` of the command line. With PHP's default, 2, on both sides there is nothing to do. |
| `opcache.revalidate_freq` above 60 | Lower it to 60 or less and set the same value for the command line, or switch off the cache of the rights. |
| `opcache.validate_timestamps=0` (files are never looked at again) | Switch off the cache of the rights. |

This switches off the cache of the rights, in `settings/override/site.ini.append.php` of Exponential:

```ini
[RoleSettings]
EnableCaching=false
```

If the file has a block `[RoleSettings]` already, change the value there: of two blocks with the same name, the later
one wins. Then clear all caches with the command below. The rights are read from the database on each request then.

After a change to a single user, the web server may use this user's earlier rights until OPcache looks at the file again,
as after a change made in Exponential itself.

## Deleting and trashing

The Platform's signals come after a removal and do not say which pages have shown the content. So all cached pages of
Exponential are cleared when a content, a location, a user or a user group is deleted or put into the trash; after
deleting a content, also the rights of all users. If the content had other content below it, a search engine
outside the database, such as Solr, can still list that content until its index is built again.

## Large changes

A change that concerns more than 100 contents or locations clears all cached pages of Exponential once instead of one
by one. A change that concerns more than 100 contents in the search index leaves them to Exponential's cronjob script
`indexcontent.php`. The number can be set in the project:

```yaml
parameters:
    ezpublish_legacy.platform_changes.limit: 100
```

## What is not covered

- **A process that is killed** between the commit and the clearing has not cleared anything. Clear all caches then,
  see below.
- **Changes written to the database directly**, without the Platform's API.
- **Transactions opened on the database connection** instead of the repository: the caches follow with the next
  change, or at the end of the request, command or message.
- **Several servers.** The bridge clears the caches this process reaches: the `var` folder of Exponential, a shared
  file cluster, or a shared store such as Valkey. A server with a `var` folder of its own that is not shared keeps
  its old caches; run the command below there.
- **Several `VarDir` settings.** The caches of the siteaccess in use are cleared.
- **Pages in progress on Exponential 6.0.14 and older.** A page that began before the change and ends after it can be
  cached with the old content there when only single pages are cleared.

This command clears everything, on the server on which it is run:

```bash
php bin/console ezpublish:legacy:script bin/php/ezcache.php --clear-all
```

## Own services with the tag `ezpublish.api.slot`

Slots of a project work as before, also with the parent service `ezpublish_legacy.signalslot.base`. The bridge's own
services `ezpublish_legacy.signalslot.*` with a single signal each are replaced by the service
`ezpublish_legacy.platform_changes.slot`. Their classes in `mvc/SignalSlot` are still there for projects that extend them.
