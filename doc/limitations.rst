Limitations
===========

The migrator renames text. It knows the names of the six Sonata packages that
Vivace continues, and it reports what it cannot do. Keep the following in mind.

Text, Not Meaning
-----------------

The rules rename exact names. A name that your code builds from pieces at
runtime (``'sonata' . '_admin'``) contains none of them and stays as it is.
Look through the names under "Other Sonata names, to review" in the
:doc:`report </report>`: they show where such pieces remain.

The migrator does not apply the catch-all rules of Vivace Core. Names of your
own that start with ``sonata_`` or ``sonata.`` and match no specific rule stay
unchanged, and so do the roles derived from them. That is intended: they keep
working, because nothing in Vivace depends on them.

Data Outside the Repository
---------------------------

The migrator changes files in the git working tree, nothing else:

* roles and ACL entries in the database keep their old names (see
  :ref:`roles and ACL entries <migrator-database>`);
* console commands in cron jobs, deployment scripts and CI configuration
  outside the repository keep their old names;
* files that git ignores, and the directories ``vendor/``, ``var/``,
  ``node_modules/`` and ``public/bundles/``, are not migrated, nor are the lock
  files;
* symbolic links are neither followed nor changed.

Packages Vivace Does Not Take Over
----------------------------------

The migrator cannot move a Sonata bundle that Vivace does not take over. A
bundle that requires one of the six Sonata core packages, such as
SonataUserBundle, cannot run next to Vivace: replace or remove it before you
migrate. The same goes for bundles of other vendors that require a Sonata core
package; they need versions for Vivace.

Uses of the integrations that Vivace removed (SonataPageBundle and
SonataSeoBundle in block-bundle, SonataNewsBundle, SonataDashboardBundle,
Symfony CMF) are reported, not changed.

Built Assets of Other Bundles
-----------------------------

JavaScript and CSS that other bundles ship in built form and that use Sonata's
CSS classes, data attributes or events (``sonata-ba-*``,
``sonata.add_element``) are not migrated, because they live in ``vendor/`` or
``public/bundles/``. Such bundles need versions for Vivace.

composer.json in Another Format
-------------------------------

The migrator changes a ``composer.json`` only if it is formatted the way
Composer writes it. Otherwise the report lists the replacements, and you make
them by hand or with ``composer require`` and ``composer remove``.

Twig Blocks
-----------

Overridden Twig blocks are renamed in your templates, but Twig does not report
an override whose block no longer exists: it renders the parent block instead.
Only opening the pages shows whether every override still applies.
