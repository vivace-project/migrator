After the Migration
===================

The migration changed your files. Now install Vivace, adapt what lives outside
the repository, and check the application page by page.

Review and Commit
-----------------

Review the changes before anything else:

.. code-block:: terminal

    $ git add --all
    $ git diff --cached

``git add --all`` records the renamed files and directories as renames. Commit
the result on its own, before you make further changes, so that the mechanical
part of the migration stays easy to review.

Install Vivace
--------------

Before running ``composer update``, remove the ``SonataDoctrineBundle``
registration from ``config/bundles.php`` if it was registered solely for
Sonata Admin. If your application uses the bundle, require
``sonata-project/doctrine-extensions`` directly.

Install the Vivace packages, install their assets and clear the cache:

.. code-block:: terminal

    $ composer update
    $ php bin/console assets:install
    $ php bin/console cache:clear

``composer update`` replaces the Sonata packages with the Vivace packages and
writes ``composer.lock`` again; the migrator does not touch it. Before you run
it, make sure that the packages the report lists in bold under "Sonata packages
that Vivace does not take over" are gone: they would pull the Sonata core
packages back in.

``assets:install`` writes the assets of the Vivace bundles to
``public/bundles/`` (``public/bundles/vivaceadmin/`` and so on), which your
migrated templates now reference.

If your application builds its own assets (with AssetMapper or Webpack Encore,
for example), build them again: their sources were migrated, the built files
in ignored directories were not.

.. _migrator-database:

Roles and ACL Entries in the Database
-------------------------------------

The migration changes files, not data. Roles and ACL entries keep their old
names in the database, while the application now asks for the new ones.

Roles
~~~~~

``ROLE_SONATA_ADMIN`` is now ``ROLE_VIVACE_ADMIN``, the default of
``vivace_admin.security.role_admin``: the role that sees the top navigation
bar and the dropdown groups regardless of their configuration. The migrator
renamed it in your files, ``security.yaml`` included.

The role security handler derives the roles of an admin from its code:
``ROLE_<CODE>_<ACTION>``, with the dots of the code as underscores. If the
migration changed an admin code (``sonata.admin.product`` became
``vivace.admin.product``), the admin now asks for
``ROLE_VIVACE_ADMIN_PRODUCT_EDIT`` instead of
``ROLE_SONATA_ADMIN_PRODUCT_EDIT``. The migrator does not rename these composed
roles: the report lists them with "(stays)". Rename them in
``security.yaml`` (for example in ``role_hierarchy``) yourself.

Then rename both kinds of roles wherever your application stores them: in the
roles of your user records (a JSON column of the user table, a table of
roles, ...) and in any other data that holds role names.

Admins whose codes did not change, such as ``admin.product``, keep their roles
(``ROLE_ADMIN_PRODUCT_EDIT``).

ACL
~~~

If your application uses the ACL security handler:

* **Role security identities** hold role names. Rename ``ROLE_SONATA_ADMIN``
  and the composed roles of changed admin codes in the security identities
  table of the ACL (``acl_security_identities`` by default, column
  ``identifier``), the same way as in the user records.
* **The ACL of an admin** is stored under the admin's class and code
  (``acl_object_identities``, column ``object_identifier``). If the migration
  changed an admin code, install the admin ACLs again under the new codes:

  .. code-block:: terminal

      $ php bin/console vivace:admin:setup-acl

  The command creates the ACL of every admin with the roles derived from its
  current code. Entries you added to the old ACLs by hand are not taken over.

The ACLs of your records (object ACLs) belong to the entity classes and their
IDs, which the migration does not change.

Scripts Outside the Repository
------------------------------

Rename the console commands in cron jobs, deployment scripts and CI
configuration that live outside the repository:

======================  ========================
Before                  After
======================  ========================
``sonata:admin:*``      ``vivace:admin:*``
``make:sonata:admin``   ``make:vivace:admin``
``debug:sonata:block``  ``debug:vivace:block``
======================  ========================

Check the Application
---------------------

* Open every page that has a template override or a form theme of your own.
  Twig falls back silently when a block name does not match, so an override of
  a renamed block (``sonata_head_title``, ``sonata_type_model_list_widget``,
  ...) that the migration missed shows the default instead of an error.
* Check JavaScript and CSS of other bundles that hook into the admin through
  Sonata's CSS classes, data attributes or events: their built assets were not
  migrated.
* Go through the names under "Other Sonata names, to review" in the report.
* Run your tests.

Then run the migrator once more; it should report ``Nothing to migrate.``:

.. code-block:: terminal

    $ vendor/bin/vivace-migrator migrate --dry-run

Remove the Migrator
-------------------

Once your application runs on Vivace, remove the migrator:

.. code-block:: terminal

    $ composer remove --dev vivace-project/migrator
