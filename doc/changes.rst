What the Migration Changes
==========================

The migrator applies the same rename rules that build Vivace Core from the
Sonata sources, with a profile for applications. Each rule renames an exact
name within fixed boundaries, the longest name first, in one pass over a file.
Everything around the renamed names stays byte for byte as it was, so the
formatting of your files does not change.

It is not a global replacement of "Sonata". The catch-all rules of Vivace Core
for anything starting with ``sonata_``, ``sonata.`` or ``ROLE_SONATA_`` do not
apply to applications, because they would also rename the names of Sonata
bundles that Vivace does not take over and names of your own. Every public
name of the six packages has a rule of its own instead.

Which Files
-----------

The migrator reads every file git knows in the application: tracked files and
untracked files that git does not ignore. It skips:

* the directories ``.git/``, ``vendor/``, ``var/``, ``node_modules/`` and
  ``public/bundles/`` (``assets:install`` writes the installed bundle assets
  again);
* the lock files ``composer.lock``, ``symfony.lock``, ``package-lock.json``,
  ``yarn.lock`` and ``pnpm-lock.yaml``;
* symbolic links.

Binary files (images, fonts, archives, PDF files and every file that contains
a NUL byte) keep their content, but their names follow the rules like those of
all other files.

Names
-----

These are the main renames. The complete list is in the rule files of the
package, ``rules/*.yaml`` in ``vendor/vivace-project/migrator/``.

PHP Namespaces and Bundle Classes
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

==================================  ==========================
Sonata                              Vivace
==================================  ==========================
``Sonata\AdminBundle\``             ``Vivace\AdminBundle\``
``Sonata\DoctrineORMAdminBundle\``  ``Vivace\AdminORMBundle\``
``Sonata\BlockBundle\``             ``Vivace\BlockBundle\``
``Sonata\Exporter\``                ``Vivace\Exporter\``
``Sonata\Form\``                    ``Vivace\Form\``
``Sonata\Twig\``                    ``Vivace\Twig\``
``SonataAdminBundle``               ``VivaceAdminBundle``
``SonataDoctrineORMAdminBundle``    ``VivaceAdminORMBundle``
``SonataBlockBundle``               ``VivaceBlockBundle``
``SonataExporterBundle``            ``VivaceExporterBundle``
``SonataFormBundle``                ``VivaceFormBundle``
``SonataTwigBundle``                ``VivaceTwigBundle``
==================================  ==========================

Namespaces are also renamed where they appear escaped (``Sonata\\AdminBundle``
in JSON and strings) or URL-encoded (``Sonata%5CAdminBundle``).

Configuration, Services and Security
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

===============================  ======================
Sonata                           Vivace
===============================  ======================
``sonata_admin``                 ``vivace_admin``
``sonata_doctrine_orm_admin``    ``vivace_admin_orm``
``sonata_block``                 ``vivace_block``
``sonata_exporter``              ``vivace_exporter``
``sonata_form``                  ``vivace_form``
``sonata_twig``                  ``vivace_twig``
``sonata.admin.*``               ``vivace.admin.*``
``sonata.admin_doctrine_orm.*``  ``vivace.admin_orm.*``
``sonata.block.*``               ``vivace.block.*``
``sonata.exporter.*``            ``vivace.exporter.*``
``sonata.form.*``                ``vivace.form.*``
``sonata.twig.*``                ``vivace.twig.*``
``sonata.admin`` (service tag)   ``vivace.admin``
``sonata.block`` (service tag)   ``vivace.block``
``ROLE_SONATA_ADMIN``            ``ROLE_VIVACE_ADMIN``
``_sonata_*`` (route defaults)   ``_vivace_*``
===============================  ======================

The configuration roots come first: ``sonata_admin:`` in
``config/packages/*.yaml`` becomes ``vivace_admin:``. Service ids and tags
follow in your service definitions, and so do admin codes that start with
``sonata.admin.``. The roles that the role security handler derives from such a
code (``ROLE_SONATA_ADMIN_PRODUCT_EDIT`` for ``sonata.admin.product``) change
with the code, but the migration does not rename them in ``security.yaml`` or
in the database: the report lists them as a :doc:`manual step </report>`.
The XML namespaces of the configuration move from
``sonata-project.org`` and ``sonata-project.com`` to
``https://vivace-project.org/schema/dic/``.

Templates and Translations
~~~~~~~~~~~~~~~~~~~~~~~~~~

==============================================  ==============================================
Sonata                                          Vivace
==============================================  ==============================================
``@SonataAdmin``, ``@!SonataAdmin``             ``@VivaceAdmin``, ``@!VivaceAdmin``
``@SonataDoctrineORMAdmin``                     ``@VivaceAdminORM``
``@SonataBlock``                                ``@VivaceBlock``
``@SonataForm``                                 ``@VivaceForm``
``@SonataTwig``                                 ``@VivaceTwig``
``sonata_head_title``, ``sonata_wrapper``, ...  ``vivace_head_title``, ``vivace_wrapper``, ...
``sonata_type_*`` (form blocks)                 ``vivace_type_*``
``sonata_urlsafeid``, ``sonata_xeditable_*``    ``vivace_urlsafeid``, ``vivace_xeditable_*``
``sonata_block_*`` (Twig functions)             ``vivace_block_*``
``sonata_admin``, ``sonata_config`` (globals)   ``vivace_admin``, ``vivace_config``
``SonataAdminBundle`` (translation domain)      ``VivaceAdminBundle``
==============================================  ==============================================

The 25 Twig blocks of the layouts and list templates that applications
override are renamed (``sonata_breadcrumb``, ``sonata_header``,
``sonata_page_content``, ``sonata_tab_content``, ...), and so are the form
blocks ``sonata_type_*``. Twig falls back silently when a block name does not
match, which is why the report asks you to open every page with an override.

The template ``Menu/sonata_menu.html.twig`` becomes
``Menu/vivace_menu.html.twig``, the menu provider ``sonata_group_menu``
becomes ``vivace_group_menu``.

CSS, JavaScript and Assets
~~~~~~~~~~~~~~~~~~~~~~~~~~

Every name with the prefix ``sonata-`` becomes ``vivace-``: CSS classes and ids
(``sonata-ba-list`` becomes ``vivace-ba-list``), data attributes
(``data-sonata-select2``) and Stimulus identifiers. The vendor name
``sonata-project`` is never touched by this rule. Further:

* the JavaScript event ``sonata.add_element`` becomes ``vivace.add_element``;
* the global ``sonataApplication`` becomes ``vivaceApplication``;
* the storage key ``sonata_sidebar_hide`` becomes ``vivace_sidebar_hide``;
* the asset paths ``bundles/sonataadmin``, ``bundles/sonataform`` and
  ``bundles/sonatatwig`` become ``bundles/vivaceadmin``, ``bundles/vivaceform``
  and ``bundles/vivacetwig``.

Console Commands
~~~~~~~~~~~~~~~~

======================  ======================
Sonata                  Vivace
======================  ======================
``sonata:admin:*``      ``vivace:admin:*``
``make:sonata:admin``   ``make:vivace:admin``
``debug:sonata:block``  ``debug:vivace:block``
======================  ======================

The migrator renames them in the files of your repository (``composer.json``
scripts, ``Makefile``, deployment scripts). Commands outside the repository are
a :doc:`manual step </report>`.

For example, this template override:

.. code-block:: html+twig

    {# templates/admin/product_edit.html.twig (before) #}
    {% extends '@SonataAdmin/CRUD/edit.html.twig' %}

    {% block sonata_tab_content %}
        {{ parent() }}
        <div class="sonata-ba-collapsed-fields">{{ object.name|sonata_urlsafeid }}</div>
    {% endblock %}

becomes:

.. code-block:: html+twig

    {# templates/admin/product_edit.html.twig #}
    {% extends '@VivaceAdmin/CRUD/edit.html.twig' %}

    {% block vivace_tab_content %}
        {{ parent() }}
        <div class="vivace-ba-collapsed-fields">{{ object.name|vivace_urlsafeid }}</div>
    {% endblock %}

Files and Directories
---------------------

The names of files and directories pass through the same rules, segment by
segment, so that a reference and the file it names always match:

=================================================================  =================================================================
Before                                                             After
=================================================================  =================================================================
``config/packages/sonata_admin.yaml``                              ``config/packages/vivace_admin.yaml``
``config/routes/sonata_admin.yaml``                                ``config/routes/vivace_admin.yaml``
``templates/bundles/SonataAdminBundle/standard_layout.html.twig``  ``templates/bundles/VivaceAdminBundle/standard_layout.html.twig``
``translations/SonataAdminBundle.de.xliff``                        ``translations/VivaceAdminBundle.de.xliff``
=================================================================  =================================================================

Bundle overrides in ``templates/bundles/`` therefore keep working, and so do
route imports:

.. code-block:: yaml

    # config/routes/vivace_admin.yaml
    admin_area:
        resource: '@VivaceAdminBundle/Resources/config/routing/vivace_admin.xml'
        prefix: /admin

Files of your own whose names start with ``sonata-`` are renamed as well
(``public/sonata-logo.png`` becomes ``public/vivace-logo.png``), together with
the references to them.

composer.json
-------------

In every ``composer.json`` of the repository, the migrator replaces the six
Sonata core packages in ``require`` and ``require-dev`` with the Vivace
packages and the constraint ``^1.0``, in place, so the order of the
requirements stays:

.. code-block:: diff

     "require": {
         "php": "^8.2",
    -    "sonata-project/admin-bundle": "^4.30",
    -    "sonata-project/doctrine-orm-admin-bundle": "^4.18",
    +    "vivace-project/admin-bundle": "^1.0",
    +    "vivace-project/admin-orm-bundle": "^1.0",
         "symfony/framework-bundle": "^7.4"
     }

Then the text rules run on the rest of the file, ``scripts`` for example.

The migrator changes a ``composer.json`` only if it is formatted the way
Composer writes it (four spaces of indentation, unescaped slashes and
Unicode characters, a line break at the end). Otherwise it leaves the file alone, and the report lists the
replacements to make by hand or with ``composer require`` and
``composer remove``. The same goes for a file that is not valid JSON.

Packages that ``composer.json`` does not list directly, such as
``sonata-project/block-bundle`` when only the admin bundle requires it, are not
added: the Vivace packages require each other the same way. ``composer.lock``
is not changed; ``composer update`` writes it again (see
:doc:`/after-migration`).

What Stays
----------

* The names of the Sonata bundles that Vivace does not take over:
  ``SonataUserBundle``, ``sonata_user``, ``sonata.media.``, the
  ``sonata-project/*`` packages of these bundles and so on. The report lists
  them separately from the names that need a review.
* Names of your own that start with ``sonata_`` or ``sonata.`` and match no
  rule, such as an admin code ``sonata.product``.
* Everything outside the repository: the database, the cache, cron jobs and
  deployment scripts. See :doc:`/after-migration`.
