# Security and trusted inputs

## Private vulnerability reporting

Report suspected vulnerabilities privately to <contact@zlatanstajic.com>.
The repository's [security policy](https://github.com/zlatanstajic/php-library/blob/master/SECURITY.md)
describes report contents and coordinated disclosure. Keep sensitive details out
of public issues and pull requests.

## Remote requests

`Web_Service` sends requests to the URL supplied by the caller.
`Website::image_size()` and `File::image()` can also read remote images through
PHP's configured stream wrappers by default. Both APIs accept an
`Image_Access_Policy`: `TRUSTED` preserves remote image reads, while
`LOCAL_ONLY` rejects every URI scheme before image access. This permits plain
local paths only; it does not establish that a local path is safe or authorized
for the current user. Applications must still authorize local paths. Remote
destination allowlists remain an application concern, so validate schemes and
destinations before using the trusted default with user-controlled locations,
including restrictions on internal services.

```php
File::image($name, Image_Access_Policy::LOCAL_ONLY);
new Website(['name' => 'Example', 'host' => 'https://example.com/', 'made' => '2024',
    'image_policy' => Image_Access_Policy::LOCAL_ONLY]);
```

When migrating this branch's boolean options, replace `File::image($name,
true)` with the enum case, and replace `image_local_only => true` with
`image_policy => Image_Access_Policy::LOCAL_ONLY`. The trusted behavior is the
default for one-argument `File::image()` and an omitted `Website` policy.

## Files and downloads

File, directory, spreadsheet and sorter helpers use caller-supplied paths.
Keep paths within application-owned directories and authorize access before
reading, writing, importing or serving a file. `File::prepare_download()` checks
file existence and readability; it does not check whether the current user is
allowed to download that file.

Spreadsheet exports may interpret values as formulas. For XLSX and XLS exports,
configure untrusted text columns with `data_types` entries using `type => 'TEXT'`,
as shown in [Files and spreadsheets](files.md). That option does not sanitize CSV
or OSP exports; apply an application policy before opening untrusted exported
values in a spreadsheet program.

## Database dumps and credentials

Keep `Dump`'s executable, database names, connection settings and destination
under trusted configuration. Separate process arguments preserve argument
boundaries but do not authorize an executable, validate database names as path
components, or restrict access to a destination. Store dump files outside
web-served directories and restrict their filesystem permissions.

`Dump` starts the configured executable directly with separate arguments and
supplies the password through `MYSQL_PWD` in the child environment. The password
is absent from shell command text and the executable's argument list, but local
process inspection may expose the child environment. MySQL also
[discourages `MYSQL_PWD`](https://dev.mysql.com/doc/refman/8.0/en/environment-variables.html).
Run dumps only in a trusted process environment with credentials limited to the
required databases. Protect the generated SQL files as well, since they contain
the dumped data.

Keep recorded database errors and PHP warnings in access-controlled logs rather
than showing them to visitors; they can contain connection or filesystem details.

## HTML and passwords

`Website::meta()` escapes its metadata values. Asset paths and inline content
passed to `head()` or `bottom()`, and creator data rendered by `signature()` or
`signature_hidden()`, are trusted configuration rather than an HTML sanitizer.
Do not populate these values directly from request input.

Use `Password::hash()` and `Password::verify()` for password storage. The
deprecated encoding, digest and strength helpers are compatibility APIs; encoding
and digests are not substitutes for password hashing.
