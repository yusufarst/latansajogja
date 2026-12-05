# Font sources

Fonts embedded in generated PDF documents (docs/09-DOCUMENTS.md §3, docs/02-ARCHITECTURE.md §6.4). They are read from this folder only; nothing is fetched at run time.

| Files                                                                                                                 | Upstream project                                      | Version | Licence                                                  | Licence text             |
| --------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- | ------- | -------------------------------------------------------- | ------------------------ |
| `LiberationSans-Regular.ttf`, `LiberationSans-Bold.ttf`, `LiberationSans-Italic.ttf`, `LiberationSans-BoldItalic.ttf` | Liberation Fonts (https://github.com/liberationfonts) | 2.1.5   | SIL Open Font License 1.1                                | `LICENSE-Liberation.txt` |
| `DejaVuSans.ttf`, `DejaVuSans-Bold.ttf`                                                                               | DejaVu Fonts (https://dejavu-fonts.github.io)         | 2.37    | Bitstream Vera licence with public-domain DejaVu changes | `LICENSE-DejaVu.txt`     |

Both sets were copied unmodified from the Debian packages `fonts-liberation` 1:2.1.5-3 and `fonts-dejavu-core` 2.37-8; the licence files are the packages' `/usr/share/doc/<package>/copyright` files.

Liberation Sans is the default document font (Arial-metric); DejaVu Sans is the fallback for symbols.
