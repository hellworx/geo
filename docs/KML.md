# KML and KMZ

KML 2.2/2.3 (namespace `http://www.opengis.net/kml/2.2`) and the Google `gx`
extension are read into a typed tree on the common document. KMZ is the ZIP
packaging of a KML document plus resources.

## Model

`Model\Document::getKml()` returns `Model\Kml\KmlRoot` (`rootType = "KML"`),
which holds the root namespace declarations, an optional
`NetworkLinkControl`, and one or more features. Containers (`Document`,
`Folder`) nest arbitrarily.

| Area | Classes |
|---|---|
| Features | `Kml\Placemark`, `Kml\NetworkLink`, `Kml\GroundOverlay`, `Kml\ScreenOverlay`, `Kml\PhotoOverlay` |
| Containers | `Kml\Document`, `Kml\Folder` |
| Geometries | `Kml\Geometry\Point`, `LineString`, `LinearRing`, `Polygon`, `MultiGeometry`, `Model`, `GxTrack`, `GxMultiTrack`, `GxLatLonQuad` |
| Styles | `Presentation\Style`, `StyleMap`, `Pair`, `IconStyle`, `LabelStyle`, `LineStyle`, `PolyStyle`, `BalloonStyle`, `ListStyle` |
| Views/time/regions | `Presentation\Camera`, `LookAt`, `TimeStamp`, `TimeSpan`, `Region`, `LatLonAltBox`, `Lod` |
| Other presentation | `Icon`, `ResourceLink`, `Vec2`, `HotSpot`, `Orientation`, `Scale`, `Location`, `ViewVolume`, `ImagePyramid` |
| Extended data | `Model\Data\ExtendedData`, `Data`, `Schema`, `SchemaData`, `SimpleData`, `SimpleField`, `GxSimpleArrayField`, `GxSimpleArrayData` |
| NetworkLinkControl/Update | `Kml\NetworkLinkControl`, `Update`, `UpdateGroup` |
| Tours | `Kml\Tour`, `Playlist`, `FlyTo`, `AnimatedUpdate`, `TourControl`, `Wait`, `SoundCue`, `ViewerOptions` |

Every typed object also models identity (`id`, `targetId`), common feature
fields, and the relevant `gx` variants.

KML has its own geometry classes, because KML adds `extrude`, `tessellate` and
`altitudeMode`, but they share `Model\Geometry\Position`. See
[Model.md](Model.md#kml-tree).

## Preservation

Anything not modelled is kept as generic XML instead of being dropped:

- Unmodelled child markup goes into the owning object's `getUnknown()` bag and
  is written back.
- Atom `author`/`link` and xAL `AddressDetails` stay generic `XmlElement`
  subtrees.
- `description`, `BalloonStyle.text`, `linkSnippet` and tour descriptions are
  mixed content; nested markup is kept without injected indentation.

## Conventions

- Coordinates are `longitude,latitude[,altitude]`, whitespace separated;
  extra ordinates are retained. Longitudes use `[-180, 180]`, latitudes
  `[-90, 90]`.
- `Presentation\Color` keeps the source `aabbggrr` digit order and offers
  channel accessors plus `Color::fromRgba()`. A six-digit web colour is
  accepted and written as the opaque `aabbggrr` equivalent.
- KML 2.3 core-namespace `Track`, `MultiTrack`, `coord`, `angles` and
  `SimpleArrayData` are read into the same models as their gx spellings and
  written back with the `gx` prefix.
- Partial dates (`yyyy`, `yyyy-mm`, `yyyy-mm-dd`) are preserved verbatim by
  `Presentation\KmlTime`; only complete timestamps expose `DateTimeImmutable`.
- `gx:Track` maps to GPS with `GxTrack::toTrack()` / `fromTrack()`: full
  timestamps become point times; partial dates, angles and
  `gx:SimpleArrayData` stay as `gx` extensions on the matching point.
  `fromTrack()` requires a timestamp on every point.
- `KML\Converter` maps whole documents to/from GPS for the examples. It is
  intentionally lossy; styles, views, regions, overlays, folders, tours and
  ExtendedData have no GPX/GeoJSON counterpart. GPS track segments are converted
  one by one, so gaps stay gaps.

## KMZ

A KMZ contains one main KML document and optional resources. The reader picks
root `doc.kml`, then the first root-level `.kml` in lexical order, then the
first nested `.kml`. It rejects:

- absolute paths, `..` segments and backslashes in entry names
- duplicate entries and encrypted entries
- entry counts, entry sizes and total sizes above the configured caps
- suspicious compression ratios

Nothing is extracted to disk. `Model\Data\ResourceRepository` is attached to
`KmlRoot::getResources()` and reads entries lazily; `resolve()` maps relative
hrefs (including percent-encoded ones) inside the archive and refuses to escape
it. External HTTP(S) links stay external. This lazy behaviour applies to
`readFile()`; `readString()` must materialize the archive in memory because its
temporary backing file cannot outlive the call, subject to the configured size
caps.

`KMZ\Writer` stores the KML as `doc.kml` plus explicitly supplied resources in
deterministic name order. The main entry name must end in `.kml`. Resource keys
must match the hrefs used by the KML; links are never rewritten implicitly. A
document read from KMZ copies its original resources when none are supplied.
Usage, the resource API and the size caps are in [API.md](API.md#kmz-resources).

KMZ requires `ext-zip`; the rest of the library does not.

## Security and limits

- `XMLReader` with `LIBXML_NONET`; DTDs rejected, entities never loaded,
  `xsi:schemaLocation` never fetched.
- Wrong root, trailing content, invalid numbers/booleans/colors, missing
  required geometry and invalid timestamps raise
  `GeoData\Exception\ParseException`. Full timestamps must match the XSD
  dateTime form (seconds required) and be real calendar dates.
- Output validates XML 1.0 characters and finite numbers.
- Standard spellings are honoured: `Update/targetHref`, Schema field
  `displayName` and `ItemIcon/href` are child elements; `refreshMode`
  accepts `onChange`, `onInterval` and `onExpire`.
- Elements in foreign namespaces are never consumed as core KML, even when
  the local name matches.
- No remote resource is ever fetched; links stay strings.
