Running the Migration
=====================

The migrator has one command, ``migrate``. Run it from the root directory of
your application.

The Dry Run
-----------

Start with a dry run. It reads your application, works out every change and
prints the :doc:`report </report>`, but writes nothing:

.. code-block:: terminal

    $ vendor/bin/vivace-migrator migrate --dry-run

A dry run works with uncommitted changes, so you can run it at any time. It
ends with the number of files that would change, for example
``[OK] Dry run: 8 files would change.``

To keep the report, save it as Markdown:

.. code-block:: terminal

    $ vendor/bin/vivace-migrator migrate --dry-run --report=var/vivace-migration.md

The report goes to the screen in any case. ``--report`` writes it to the file
in addition.

.. caution::

    Save the report outside the files the migration reads: in ``var/``, which
    the migration never touches, or outside the application. A report in a
    directory that git does not ignore would be migrated by the next run, and
    it is full of the old names.

The Migration
-------------

Without ``--dry-run``, the migrator applies the changes to the working tree:

.. code-block:: terminal

    $ vendor/bin/vivace-migrator migrate

Before it writes anything, it checks that the tracked files have no
uncommitted changes. Then it writes the new content of every changed file,
moves renamed files and directories, keeps the file modes (an executable
script stays executable) and removes the directories that the renames left
empty. It ends with the number of changed files:

.. code-block:: text

    [OK] 8 files changed. Review them with git diff, then follow the manual steps.

The migrator never commits. Review the result with git:

.. code-block:: terminal

    $ git status
    $ git diff
    $ git add --all
    $ git diff --cached --stat

``git add --all`` stages the renames, so that ``git diff --cached`` shows them
as renames instead of a deleted and an added file. Then work through the
:doc:`manual steps of the report </report>` and continue
:doc:`after the migration </after-migration>`.

Options
-------

``--target`` (``-t``)
    **default**: ``.``

    The root directory of the application, a git working tree. Use it to
    migrate an application in another directory:
    ``vendor/bin/vivace-migrator migrate --dry-run --target=../shop``.

``--dry-run``
    Only reports what would change; writes nothing.

``--report``
    Also writes the report as Markdown to the given file. A relative path is
    relative to the current directory, not to ``--target``.

``--force``
    Applies the rules also to a project whose ``composer.json`` requires
    neither the Sonata packages that Vivace continues nor their Vivace
    successors (see below).

Run ``vendor/bin/vivace-migrator help migrate`` for a summary.

The command exits with ``0`` on success, also when there is nothing to
migrate, and with ``2`` for invalid options and errors.

Projects Without Sonata
-----------------------

The migrator works on applications that require the Sonata packages that
Vivace continues, or already their Vivace successors, when you run it again
after the migration. A project that requires neither, such as a library or a
tool whose own code names the Sonata packages on purpose, is left alone: the
command ends with ``[OK] Nothing to migrate`` and changes nothing. Use
``--force`` to apply the rules anyway.

Errors
------

The migrator stops without changing anything when:

* the target directory does not exist, or it is not a git working tree;
* the tracked files have uncommitted changes (not in a dry run): commit or
  stash them first;
* two files would get the same name, for example
  ``config/packages/sonata_admin.yaml`` and an existing
  ``config/packages/vivace_admin.yaml``: merge or remove one of them first;
* the rules would turn a part of a path into something that is not a file
  name.

A ``composer.json`` that the migrator cannot change safely is no error: the
report says why and lists the replacements to make by hand (see
:doc:`/changes`).

Running It Again
----------------

The migration is idempotent: once you have committed its result, a second run
changes nothing and ends with ``[OK] Nothing to migrate.``

Run it again after the manual steps, as a check, and whenever code with the old
names enters the application later, for example from a branch that was started
before the migration. Every report lists the manual steps again.
