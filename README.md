# MÜNSMEDIA Timeable

`Muensmedia.Timeable` enhances the usability of the official
[Neos.TimeableNodeVisibility](https://github.com/neos/timeable-node-visibility) package
by disabling or enabling nodes in the Neos backend as soon as an editor saves "Show after"
(`enableAfterDateTime`) or "Hide after" (`disableAfterDateTime`).

| no date is set                                                                            | a date is set                                                                             |
|-------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------------------|
| visibility can be changed manually                                                        | visibility is set automatically by date                                                   |
| ![image](https://github.com/user-attachments/assets/6fb18d6e-8324-4a8e-b6b3-c56a0ac8449b) | ![image](https://github.com/user-attachments/assets/7ec67ca8-3895-4af5-af90-5966329f3822) | 

_This does not completely remove the possibility to manually disable nodes via the PageTree or ContentTree._

## How it behaves

| Dates that are set              | The node is visible                |
|---------------------------------|------------------------------------|
| Show after                      | from that date on                  |
| Hide after                      | until that date                    |
| Show after, then Hide after     | between the two dates              |
| Hide after, then Show after     | except between the two dates       |

The visibility only changes when a date is saved, or when a node is created with a date. Editing anything
else leaves it as it is, so a node hidden by hand or one whose time is over stays hidden.

While a date is set, the inspector has no "Hide" toggle. A node can still be hidden through the trees,
but the next change of a date decides again, and may show it. So does clearing the dates.

## Installation

```shell
composer require muensmedia/timeable
```

This will also install `Neos.TimeableNodeVisibility` as a dependency.

### Run the background job

This package only acts when an editor saves. When a date is reached later, the job of
`Neos.TimeableNodeVisibility` has to show or hide the node, so run it regularly, for example with a cron job:

```
* * * * * cd /path/to/neos && ./flow timeablenodevisibility:execute --quiet
```

The job handles the content repository `default`. Run it with `--content-repository <id>` for every other one.
Instead of cron, a process manager can keep `./flow timeablenodevisibility:rundaemon` running.

## Upgrading from 1.0.1 or earlier

These versions could show hidden nodes again whenever one of their properties was saved. Updating does not
hide them again, so check pages and content that should be hidden. Nodes whose "Hide after" date has passed
are hidden again by the next run of the background job, but nodes hidden by hand are not.

## Why does this exist?

As noted in [neos-development-collection#4817](https://github.com/neos/neos-development-collection/pull/4817),
Neos intentionally does not implicitly hide nodes when timed visibility is configured:

> No implicit hiding of nodes anymore. The configured hidden state is always respected by Neos.
> Just the background job changes the hidden state.

As an editor, however, you expect a node to be immediately invisible once `enableAfterDateTime`
is set to a date in the future. This package fulfils that expectation by dispatching a
`DisableNodeAggregate` command on save. So the node is disabled right away, and re-enabled
automatically by the `Neos.TimeableNodeVisibility` background job when the time comes.

## Tests

Run the unit tests from the root of a Neos installation that has PHPUnit and `neos/buildessentials`:

```shell
./bin/phpunit -c Build/BuildEssentials/PhpUnit/UnitTests.xml Packages/Plugins/Muensmedia.Timeable/Tests/Unit
```
