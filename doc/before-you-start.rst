Before You Start
================

The migration itself is one command. Most of the work lies before and after
it: an application that is ready for Vivace, and the
:doc:`manual steps </report>` that no text rule can do. Check the following
first.

Requirements of Vivace
----------------------

The migrator runs on PHP 8.2 and Symfony 6.4 or higher, but Vivace Core has
higher requirements:

* PHP 8.2 or higher;
* Symfony 7.4, or 8.1 or higher;
* for ``vivace-project/admin-orm-bundle``, Doctrine ORM 2.20 or higher in
  the 2.x line, or 3.3 or higher.

If your application still runs on Symfony 6.4, upgrade Symfony first, while it
still runs on Sonata. You can install the migrator on Symfony 6.4 and run a
:doc:`dry run </running>` beforehand to see what lies ahead.

Sonata Versions
---------------

Vivace 1.0 continues the maintained branches of the Sonata packages:

============================================  ======
Sonata package                                Branch
============================================  ======
``sonata-project/admin-bundle``               4.x
``sonata-project/doctrine-orm-admin-bundle``  4.x
``sonata-project/block-bundle``               5.x
``sonata-project/exporter``                   3.x
``sonata-project/form-extensions``            2.x
``sonata-project/twig-extensions``            2.x
============================================  ======

Update your application to the latest releases of these lines before you
migrate. The migration then changes only names, and whatever behaves
differently afterwards comes from the renames, not from a jump between Sonata
versions.

Sonata Bundles That Vivace Does Not Take Over
---------------------------------------------

Vivace continues six Sonata packages. It does not take over
SonataUserBundle, SonataMediaBundle, SonataClassificationBundle,
SonataTranslationBundle, SonataIntlBundle, SonataPageBundle and
SonataDoctrineMongoDBAdminBundle, and it makes no compatibility promise for
them.

* A bundle that requires one of the six Sonata core packages cannot be
  installed next to Vivace. SonataUserBundle, for example, requires
  ``sonata-project/admin-bundle``. Replace or remove such a bundle before you
  migrate. The report lists every package in your ``composer.lock`` that
  requires a Sonata core package, also those of other vendors.
* A bundle that does not require them can stay. The migration leaves its
  names (``SonataUserBundle``, ``sonata_user``, ``sonata.media.``, ...) as they
  are.
* Vivace removed the integration of SonataPageBundle and SonataSeoBundle in
  block-bundle, which needs Sonata's own block-bundle, and every reference to
  the abandoned SonataNewsBundle, SonataDashboardBundle and Symfony CMF. It
  does not require ``sonata-project/doctrine-extensions``; keep that package
  only if your application uses it itself. Remove the ``SonataDoctrineBundle``
  registration from ``config/bundles.php`` if it was registered solely for
  Sonata Admin. The report lists the files that use any of these.

For the entity history, ``vivace-project/audit-bundle`` is the recommended
solution. The EntityAudit integration of admin-orm-bundle stays in Vivace 1.x
and goes in 2.0.

.. tip::

    Run a :doc:`dry run </running>` with ``composer.lock`` present: the report
    then shows exactly which installed packages block the migration.

A Clean Working Tree
--------------------

The migrator works on a git working tree, so that you can review every change
with ``git diff``. Before it changes anything, it checks that the tracked files
have no uncommitted changes, and it stops otherwise.

Untracked files that git does not ignore do not stop the migration, but they
are migrated as well. Commit them first, or add them to ``.gitignore``, so that
you can tell their changes apart.

A branch of its own for the migration makes the review and a rollback easy:

.. code-block:: terminal

    $ git switch -c vivace-migration
