# Changelog

## Unreleased

- Added read-only OSF (OsmAnd package) support: `Geo\OSF\OSFReader` extracts
  the GPX entries listed in `items.json` into one `Document`, preserving the
  decoded manifest in the `Metadata` property `osf`. Non-GPX items, unlisted
  entries and per-file metadata are intentionally lost; see `docs/OSF.md`.
- Renamed repository URLs and sample creators from `hellworx/geodata` to
  `hellworx/geo`.
- Made GPX file writes atomic, including the incremental `start()`/`end()` API.
- Rejected defining members of other GeoJSON types and filtered reserved
  foreign members on output.
- Validated model array elements and threw library exceptions instead of
  native `TypeError`.
- Kept KMZ temporary archives beside the destination, rejected `#` destination
  paths early and applied a normal file mode.
- Truncated KML coordinates to longitude, latitude and altitude.
- Validated KML time values against the schema union and ignored empty time
  elements on read.
- Preserved descriptions across KML and GPX.
- Split flat `coordTimes` per part for KML multi-part geometries.
- Normalized KML polygon winding.
- Made a document's feature list and bare geometry mutually exclusive.
- Bounded KML container and geometry recursion.
- Guarded GeoJSON incremental/full-document state mixing.
- Matched `TrackPointExtension` by local name as well as namespace.
- Added `docs/Algorithms.md` and corrected format documentation, including
  intentional data-loss tables.

## 0.1.0

- Initial rewrite of the former GeoData library as `hellworx/geo`.
