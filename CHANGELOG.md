# Changelog

Nothing here is written by hand. The release workflow (`.github/workflows/release.yml`) writes each version's entry
from the commits it releases, as the notes of the repository's GitHub release of that version, next to its package and
`SHA256SUMS`: the releases are the changelog. No version is written into the repository either: a release's version is
its tag ([releasing](docs/guide/releasing.md)).

## 0.0.0 (the working copy)

The development host (`bin/dev`) takes the working copy's version from this heading: a working copy is not a release.
