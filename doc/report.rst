The Report
==========

Every run prints a report in Markdown: what changed, what blocks the
migration, and what no text rule can do. Save it with ``--report`` (see
:doc:`/running`) and work through it like a checklist.

An Example
----------

This is the report of a dry run for a small application with the admin, the
ORM integration and SonataUserBundle:

.. code-block:: markdown

    # Migration to Vivace

    Application: `/var/www/shop` (dry run, nothing was written)

    ## Changes

    8 files changed, 2 of them renamed.
    - `config/packages/sonata_admin.yaml` → `config/packages/vivace_admin.yaml`
    - `templates/bundles/SonataAdminBundle/standard_layout.html.twig` → `templates/bundles/VivaceAdminBundle/standard_layout.html.twig`

    ## composer.json

    `composer.json`:
    - require: sonata-project/admin-bundle ^4.30 => vivace-project/admin-bundle ^1.0
    - require: sonata-project/doctrine-orm-admin-bundle ^4.18 => vivace-project/admin-orm-bundle ^1.0

    Then run `composer update`, `bin/console assets:install` and `bin/console cache:clear`.

    ## Sonata packages that Vivace does not take over

    - **`sonata-project/user-bundle` requires `sonata-project/admin-bundle` and cannot be installed next to Vivace.** Replace or remove it before migrating.

    ## Manual steps

    1. Database: roles and ACL entries keep their old names. Rename `ROLE_SONATA_ADMIN` and the roles composed from admin codes the migration changed (codes `sonata.admin.*` become `vivace.admin.*`) in user records, ACL security identities and `security.yaml`. Roles found in the application: `ROLE_SONATA_ADMIN` → `ROLE_VIVACE_ADMIN`, `ROLE_SONATA_ADMIN_PRODUCT_EDIT` (stays).
    2. Console commands outside this repository (cron jobs, deployment, CI): `sonata:admin:*` becomes `vivace:admin:*`, `make:sonata:admin` becomes `make:vivace:admin`, `debug:sonata:block` becomes `debug:vivace:block`. Already renamed in `bin/deploy.sh`.
    3. Templates: overridden Twig blocks and form themes were renamed (`sonata_*` blocks become `vivace_*`). Twig falls back silently when a block name does not match, so open every page with an override.
    4. Assets: built assets of other bundles that use Sonata CSS classes, data attributes or JavaScript events (`sonata-ba-*`, `sonata.add_element`) are not migrated.

    ## Left as it is

    Unchanged names of Sonata packages that Vivace does not take over:
    - `sonata-project/user-bundle`: 1, first in `composer.json`

    Other Sonata names, to review:
    - `ROLE_SONATA_ADMIN_PRODUCT_EDIT`: 1, first in `config/packages/security.yaml`

The sections are explained below. A section without content is left out,
except "Changes", "composer.json", "Manual steps" and "Left as it is".

Changes
-------

The number of changed files and the list of renamed files and directories,
old name → new name. After a migration (not a dry run), the report reminds you
to review the changes with ``git diff`` and to record the renames with
``git add --all``.

composer.json
-------------

For every ``composer.json`` of the repository, the replaced requirements as
``section: old package and constraint => new package and constraint``, or
"requires none of the Sonata core packages". If the migrator cannot change a
file safely, a line in bold says why: the file is not valid JSON, not a JSON
object, or not formatted the way Composer writes it. Make the listed
replacements by hand or with ``composer require`` and ``composer remove`` then.

The section ends with the commands to run :doc:`after the migration
</after-migration>`.

Sonata Packages That Vivace Does Not Take Over
----------------------------------------------

This section reads ``composer.lock`` and lists:

* **in bold**, every installed package, of any vendor, that requires one of
  the six Sonata core packages. It cannot be installed next to Vivace: replace
  or remove it before you migrate;
* the other ``sonata-project/*`` packages that your ``composer.json`` requires
  and that stay. Without a ``composer.lock``, the report cannot tell whether
  they require a Sonata core package and asks you to check.

Removed in Vivace
-----------------

The files that use an integration Vivace removed, grouped by what was
removed:

* SonataPageBundle and SonataSeoBundle: Vivace removed their integration in
  block-bundle, which needs Sonata's own block-bundle;
* SonataNewsBundle, SonataDashboardBundle and Symfony CMF: abandoned, Vivace
  removed every reference and the block container types;
* ``sonata-project/doctrine-extensions``: Vivace does not require it; keep it
  only if your application uses it itself.

The migrator changes nothing about these uses. Remove them, or replace the
functionality, before your application runs on Vivace.

Manual Steps
------------

The steps that text rules cannot do. The first four appear in every report.

1. **Database.** Roles and ACL entries keep their old names. Rename
   ``ROLE_SONATA_ADMIN`` and the roles composed from admin codes that the
   migration changed (codes ``sonata.admin.*`` become ``vivace.admin.*``) in
   user records, ACL security identities and ``security.yaml``. The report
   lists every ``ROLE_SONATA_*`` role it found in your files with its new name,
   or "(stays)" if no rule renames it. A composed role such as
   ``ROLE_SONATA_ADMIN_PRODUCT_EDIT`` stays in your files, but the admin it
   belongs to now asks for ``ROLE_VIVACE_ADMIN_PRODUCT_EDIT``: rename it
   yourself. See :ref:`roles and ACL entries <migrator-database>`.
2. **Console commands outside the repository.** Cron jobs, deployment and CI
   call ``sonata:admin:*``, ``make:sonata:admin`` or ``debug:sonata:block``;
   these are now ``vivace:admin:*``, ``make:vivace:admin`` and
   ``debug:vivace:block``. The report names the files of the repository where
   it already renamed them, as a hint where else to look.
3. **Templates.** Overridden Twig blocks and form themes were renamed
   (``sonata_*`` blocks become ``vivace_*``). Twig falls back silently when a
   block name does not match, so open every page with an override.
4. **Assets.** Built assets of other bundles that use Sonata CSS classes, data
   attributes or JavaScript events (``sonata-ba-*``, ``sonata.add_element``)
   are not migrated.

Further steps appear when the report finds files that need them.

If the report finds ``SonataDoctrineBundle``, check its registration in
``config/bundles.php``. When only Sonata Admin required
``sonata-project/doctrine-extensions``, ``composer update`` removes the
package. Symfony cannot boot while the missing bundle is still registered.
Remove the registration, or require the package directly if your application
uses the bundle.

Left as It Is
-------------

The names containing "sonata" that remain after the migration, each with the
number of occurrences and the first file. Each list shows at most 30 names,
followed by the number of the others; the names to review come sorted by
frequency.

* **Unchanged names of Sonata packages that Vivace does not take over:** the
  names of SonataUserBundle, SonataMediaBundle and other bundles whose names
  the migrator leaves alone. Review a name here if a manual step mentions it
  or if you remove its bundle.
* **Other Sonata names, to review:** everything else, such as composed roles,
  names of your own that start with ``sonata_`` or ``sonata.``, or names in
  comments. Check each: some are fine as they are, others need a manual
  change.
