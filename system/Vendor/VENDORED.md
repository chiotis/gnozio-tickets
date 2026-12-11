# Vendored libraries

Third-party PHP code copied into `system/Vendor/<name>/`, with license and pinned version.
Ask the maintainer before adding one (it ships to every installation).

| Library | Version | License | Why |
|---|---|---|---|
| DejaVu Sans + Sans Bold (fonts, `system/Vendor/fonts/`) | 2.37, subset | Bitstream Vera (see `fonts/LICENSE`) | Greek in PDF tickets and confirmations (ADR 0014) |

The fonts are subset with fonttools (dev only):
`pyftsubset DejaVuSans.ttf --unicodes="U+0020-007E,U+00A0-017F,U+0370-03FF,U+1F00-1FFF,U+2010-2027,U+2030,U+2039-203A,U+20AC,U+2116,U+2122,U+2190-2193,U+2212,U+2713-2714,U+25CF,U+FFFD" --no-hinting --desubroutinize --layout-features='' --drop-tables+=GSUB,GPOS,GDEF,MATH,FFTM --name-IDs='*'`
(the same for DejaVuSans-Bold.ttf).

Front-end libraries shipped in `public/assets/js/` are listed here too. Tailwind CSS is a
dev-only build tool (`package.json`) and is not shipped; only its compiled output is.
