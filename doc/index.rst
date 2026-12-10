Vivace Migrator
===============

The Vivace Migrator moves a Symfony application from the Sonata packages that
Vivace continues to Vivace. It applies the renames of Vivace Core to every file
git knows in your application (PHP, configuration, templates, translations,
CSS and JavaScript, and the names of files and directories, so that bundle
overrides follow), replaces the Sonata packages in ``composer.json`` with the
Vivace packages, and reports what text rules cannot change: Sonata bundles
that cannot run next to Vivace, roles stored in the database, console commands
in deployment scripts and the like.

Vivace 1.0 aims at functional compatibility with the Sonata packages it
continues. The database structure, the permissions, the forms, filters and
exports and the interface stay the same; the names change. The migrator makes
those renames one mechanical step. It never commits, and a second run changes
nothing.

It replaces these packages:

============================================  ===================================
Sonata                                        Vivace
============================================  ===================================
``sonata-project/admin-bundle``               ``vivace-project/admin-bundle``
``sonata-project/doctrine-orm-admin-bundle``  ``vivace-project/admin-orm-bundle``
``sonata-project/block-bundle``               ``vivace-project/block-bundle``
``sonata-project/exporter``                   ``vivace-project/exporter``
``sonata-project/form-extensions``            ``vivace-project/form-extensions``
``sonata-project/twig-extensions``            ``vivace-project/twig-extensions``
============================================  ===================================

Table of Contents
-----------------

* :doc:`Before You Start </before-you-start>` (requirements of Vivace, Sonata
  versions, Sonata bundles that Vivace does not take over, a clean working tree)
* :doc:`Running the Migration </running>` (dry run, options, saving the report,
  errors, running it again)
* :doc:`What the Migration Changes </changes>` (names, files and directories,
  ``composer.json``, what stays)
* :doc:`The Report </report>` (its sections and the manual steps)
* :doc:`After the Migration </after-migration>` (``composer update``, assets,
  cache, database roles and ACL, scripts, templates)
* :doc:`Limitations </limitations>`

Technical Requirements
----------------------

The migrator requires the following:

* PHP 8.2 or higher;
* Symfony 6.4, 7.4 or 8.x (the migrator uses ``symfony/console``,
  ``symfony/filesystem``, ``symfony/finder``, ``symfony/process`` and
  ``symfony/yaml``);
* Composer 2.2 or higher;
* git: the application must be a git working tree.

The migrator does not depend on any Sonata or Vivace package, so it installs
next to the Sonata packages of your application. Vivace itself has higher
requirements, see :doc:`/before-you-start`.

Installation
------------

Install the migrator as a development dependency of your application:

.. code-block:: terminal

    $ composer require --dev vivace-project/migrator

The package installs the command ``vendor/bin/vivace-migrator``. Read
:doc:`/before-you-start`, then see what the migration would change:

.. code-block:: terminal

    $ vendor/bin/vivace-migrator migrate --dry-run

Once your application runs on Vivace, remove the migrator again:

.. code-block:: terminal

    $ composer remove --dev vivace-project/migrator

With the Vivace CLI
~~~~~~~~~~~~~~~~~~~

The `Vivace CLI`_ comes with the migrator, so the application needs no
development dependency for the move. ``vivace migrate`` takes the same options
as ``vendor/bin/vivace-migrator migrate``:

.. code-block:: terminal

    $ vivace migrate --dry-run

.. _`Vivace CLI`: https://docs.vivace-project.org/cli/
