# Transitions

How one medium replaces the one before: with a crossfade or a wipe instead of a cut. An admin defines the transitions
in the system settings, playlists and items only choose one of them.

## Three levels

| Level         | Where                                             | Choice                                     |
|---------------|---------------------------------------------------|--------------------------------------------|
| All playlists | System settings, tab *Transitions*, *Default*     | none, or a transition                      |
| Playlist      | Gear button in the composer                       | as in the settings, none, or a transition  |
| Item          | Settings of the item                              | as the playlist, none, or a transition     |

The innermost choice counts. Audio and nested playlists have none; the items of a nested playlist follow their own
playlist, not the one around it.

The list is empty at first. A transition has a name, a type, a duration from 0.1 to 10 seconds and, depending on the
type, a variant, *Reverse* or a color.

## Types and variants

The variants are the subtypes of [SMIL 3.0](https://www.w3.org/TR/SMIL3/smil-transitions.html). The first one is the
default of SMIL.

| Type           | Variants                                                                                                                                    | Reverse                              |
|----------------|---------------------------------------------------------------------------------------------------------------------------------------------|--------------------------------------|
| `fade`         | crossfade, or through a color (`fadeToColor` and `fadeFromColor`)                                                                           | no                                   |
| `barWipe`      | `leftToRight`, `topToBottom`; the opposite directions are variants of their own and written as `direction="reverse"`                        | see the variants                     |
| `irisWipe`     | `rectangle`, `diamond`                                                                                                                      | closes from the outside              |
| `clockWipe`    | `clockwiseTwelve`, `clockwiseThree`, `clockwiseSix`, `clockwiseNine`                                                                        | counterclockwise                     |
| `snakeWipe`    | `topLeftHorizontal`, `topLeftVertical`, `topLeftDiagonal`, `topRightDiagonal`, `bottomRightDiagonal`, `bottomLeftDiagonal`                  | the same way from its end            |
| `barnDoorWipe` | `vertical` (opens to the left and right), `horizontal` (to the top and bottom), `diagonalBottomLeft`, `diagonalTopLeft`                      | closes from the outside              |
| `ellipseWipe`  | `circle`, `horizontal` (wide), `vertical` (high)                                                                                            | closes from the outside              |
| `diagonalWipe` | `topLeft`, `topRight`                                                                                                                       | from the opposite corner             |

What a player shows depends on the player. garlic-player plays a type it does not know as a crossfade.

With a color the duration counts twice: the medium before fades into the color, then the new one out of it.

## What the players get

The index of the player has the definitions of all transitions in its `<head>`:

```xml
<transition xml:id="default" type="fade" dur="0.5s" />
<transition xml:id="transition-1" type="fade" dur="0.5s" />
<transition xml:id="transition-2" type="clockWipe" subtype="clockwiseTwelve" direction="reverse" dur="1s" />
<transition xml:id="transition-3" type="fade" subtype="fadeFromColor" fadeColor="#000000" dur="1s" />
<transition xml:id="transition-3-out" type="fade" subtype="fadeToColor" fadeColor="#000000" dur="1s" />
```

The media in the exported playlists only name them:

```xml
<img src="a.jpg" transIn="default" transOut="default-out" />
<img src="b.jpg" transIn="transition-2" transOut="transition-2-out" />
```

- A change of a transition or of the default needs no export, the players get it with the next index. Only another
  choice for a playlist or an item needs one.
- `-out` is defined only for a fade through a color. For the other types it does not exist, and the players ignore it:
  a `transOut` would also change the start of the next medium.
- `default` is missing when there is no default. An item with *none* has no attributes.
- The ids are never used again. Where a deleted transition is still chosen the definition is missing and the player cuts;
  the dialogs show *none*.
- Only the index of garlic-player has the transitions (`templates/player/index/garlic.smil.mustache`).

## The picture of the medium before

A crossfade or wipe needs the last picture of the medium before. SMIL keeps it with `fillDefault`:

- With a default the index has `<body fillDefault="transition">`, otherwise `remove`.
- A playlist has *After the end of a medium* in its settings (gear button). With *inherit* nothing is written, unless
  the playlist or one of its items has a transition of its own: then the export writes `fillDefault="transition"`.
- Any other value is written as it was chosen. With `remove` there is no picture left to fade from.

## In the code

- `src/Shared/Transitions/` has the transitions: `TransitionType` and `TransitionVariant` say what there is,
  `Transition::toSmil()` writes the definition, `TransitionService` saves the list (module admin of system only).
- `TransitionStore` keeps the list in `var/settings/transitions.json`, so an index needs no query for it. An invalid
  entry in the file is left out.
- `src/Modules/Playlists/Helper/TransitionChoice.php` is the choice of a playlist or an item, stored as `transition` in
  their column `properties`: missing (inherit), `none` or the id.

A new type needs a case in `TransitionType` with its variants, new subtypes a case in `TransitionVariant`, and the
texts `transition_type_<type>` and `transition_variant_<type>_<variant>` in `translations/*/system.ini`.
