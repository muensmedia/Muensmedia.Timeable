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

| Dates set                   | Visible                      |
|-----------------------------|------------------------------|
| Show after                  | from that date               |
| Hide after                  | until that date              |
| Show after, then Hide after | between the two dates        |
| Hide after, then Show after | except between the two dates |

Visibility only changes when a date is saved. Clearing all dates keeps the current state, and the "Hide"
toggle takes over again.

## Installation

```shell
composer require muensmedia/timeable
```

This will also install `Neos.TimeableNodeVisibility` as a dependency.

### Background job

Dates reached later are applied by `Neos.TimeableNodeVisibility`, so run its job regularly:

```
* * * * * cd /path/to/neos && ./flow timeablenodevisibility:execute --quiet
```

## Upgrading

- From 1.0.1 or earlier: hidden nodes could be shown when a property was saved. Check content that should be hidden.
- From 1.0.2 or earlier: clearing a date no longer shows a hidden node. Use the "Hide" toggle.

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

From the root of a Neos installation with PHPUnit and `neos/buildessentials`:

```shell
./bin/phpunit -c Build/BuildEssentials/PhpUnit/UnitTests.xml Packages/Plugins/Muensmedia.Timeable/Tests/Unit
```
