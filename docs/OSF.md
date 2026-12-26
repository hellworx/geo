# OSF

An `.osf` file is an OsmAnd package: a renamed ZIP archive whose root
`items.json` manifest lists the files it carries. OsmAnd uses the same
container for backups, plugins, maps and profiles; this library supports
only the GPX subset, as a reader.

`OSFReader` extracts the GPX entries listed in the manifest and returns
the same `Model\Document` as every other reader. There is no `OSFWriter`:
the manifest display options and the per-file split do not survive in the
shared model, so a faithful write-back is not possible.

## Mapping

| `items.json` / entry | Model |
|---|---|
| `items[].type === "GPX"`, `file` | parsed with `GPXReader`; features flattened into one list, in manifest order |
| `version`, all `items[]` entries | decoded manifest, stored in `Metadata` property `osf` |
| other item types (`FAVOURITES`, `GLOBAL`, `PROFILE`, …) | skipped |
| entries not listed in the manifest | ignored |

The manifest is authoritative: only files it lists are read, and only
`GPX` items. A `file` value may start with `/` (the sample does); the
leading slash is stripped before lookup. GPX content keeps full GPX
fidelity, including OsmAnd `osmand:` point extensions such as `speed`,
`hdop` and `osmand:activity` in metadata extensions.

## Lossiness

| Lost or degraded | Details |
|---|---|
| non-GPX items | profiles, settings, plugins, maps and other entries are skipped |
| unlisted entries | files present in the ZIP but absent from `items.json` are ignored |
| per-file metadata | each inner GPX has its own metadata, creator and bbox; only the flattened feature list is kept |
| display options | `show_arrows`, `line_style`, `total_distance`, `time_span`, … are preserved only as decoded manifest data in `Metadata` property `osf`; no writer emits them |

The manifest is stored as a decoded associative array, not byte-for-byte
verbatim JSON. `Metadata` properties are not written by any format, so
the manifest does not leak into GeoJSON, GPX, KML or KMZ output.

## Input limits

`OSFReader` validates the archive before parsing, like `KMZReader`:

- absolute paths, `..` segments, backslashes and `#` in entry names
- duplicate entries and encrypted entries
- entries reporting negative sizes, or non-empty entries with zero
  compressed bytes
- archives above the entry count, per-entry size, total size or
  compression ratio limits (configurable in the `OSFReader` constructor)

A ZIP without a root `items.json`, or with a malformed manifest, is
rejected. A manifest item with a missing, non-string or unsafe `file`
value is rejected. The archive is not extracted to disk; entries are
read one at a time with `ZipArchive::getFromName()`, so each inner GPX
is parsed before the next entry is read. The returned `Document` still
holds every extracted feature in memory.

OSF requires `ext-zip`; the rest of the library does not. There is no
streaming API for OSF: `readFile()` and `readString()` only.

## Usage

```php
use Geo\OSF\OSFReader;
use Geo\GeoJSON\GeoJSONWriter;

$document = (new OSFReader())->readFile('trips.osf');
(new GeoJSONWriter())->writeFile($document, 'trips.geojson');

$manifest = $document->getMetadata()?->getProperty('osf');
```
