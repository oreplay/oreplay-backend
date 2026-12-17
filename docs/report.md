# Re-uploads: decisions for #83, #84 and #86

Branch `bug/83-86-reupload-runner-details`, compared with PR #88.

## Decisions

| # | Decision and why                                                                                                                                                                                                                                                                      | What to watch |
|---|---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|---|
| 1 | **Only a full download replaces a result.** `res_splits` and `res_finish` empty every result field they leave out; radios, start lists and totals only add what they send. A download is the runner's whole result, a radio only part of it. Runner and team results behave the same. | — |
| 2 | **"Empty" means what a first upload leaves**, e.g. position `0` and no finish time, so a re-uploaded result reads like one uploaded once.                                                                                                                                             | — |
| 3 | **A runner or team field the upload sends always wins, even `""`; a field it leaves out stays.** The timing software is the source of truth for what it sends, and older clients that omit a field don't wipe it.                                                                     | Software that sends `""` by mistake empties the field. |
| 4 | **Corrections happen in the importers, not in the shared matching code.** Rankings use that code to copy runners between stages and must never be corrected by an upload.                                                                                                             | — |
| 5 | **Rankings take no uploads**, so runners removed from a ranking need no protection. Uploads into a ranking stage are refused (`RankingStageException`).                                                                                                                               | — |
| 6 | **`sicard_alt` and `bib_alt` are never stored.** Nothing in oreplay uses them and some timing software doesn't send them. I prefer to keep complexity low.                                                                                                                            | — |
| 7 | **Teams:** name, NC, eligibility and club are corrected, and team results are reset like runner results.                                                                                                                                                                              | — |
| 8 | **`db_id` is corrected like any other field.** The desktop client's `db_id` is stable, and correcting it keeps each person's data right when a bib moves to someone else.                                                                                                             | — |
| 9 | **No extra code for bibs moving within one upload** (no re-indexing, no "first row wins"). A bib corrected between two uploads is common and works; a bib handed to another runner in the same upload is rare. It happens to come out right today, and two tests pin it.              | — |
| 10 | **Two runners with the same bib in one upload are not handled.** It shouldn't happen in a correct event, and an event reset fixes it.                                                                                                                                                 | Both rows merge into one runner with the last row's details; the upload reports "Duplicated runner". |
| 11 | **A download that leaves out the start time empties it too**, as decision 1 says for every result field, with no exception for the start list's time. In the 10 real events with both a start list and a result list (7,843 runners in both), individual events never lose a start time this way. The only cases are 4 DNS relay runners in Jukola 2025, whose start time was only a forecast for a leg they never ran, so showing DNS without a time is right. An exception would add code for a case that doesn't happen. | Not checked for the desktop client reading the OE/OS database; no real pair of uploads from that path exists. |
| 12 | **IOF XML fallbacks may overwrite stored details.** When an element is missing, `IofClassMapper` fills in `'M'` for sex and `''` for bib and names, so on the XML path "missing" and "empty" are the same thing and both replace what is stored (decision 3). We accept it because a timing software either always writes these details for an event or never does: they don't appear in one export and vanish from the next. In the real events with both lists, comparing each stage's start list with that same stage's result lists, no runner lost a sex or a bib. The only differences came from comparing different stages or different programs. Uploading one event from two programs is not supported, so it needs no handling. | — |

## Compared with PR #88

| Topic | PR #88 | This branch |
|---|---|---|
| Which uploads reset results | Every upload except a radio after a splits download, so a radio after `res_finish` erases the finish data (review: Must fix) | Only downloads (1) |
| Reset values | Raw schema defaults (`"0"` as a string) | Converted through the column type |
| Field sent as `""` | **Ignored** | **Stored (3)** |
| Rankings | Separate path in `duplicateIfNotExists()` | Never reached by corrections (4), and uploads refused (5) |
| Removed from ranking | Kept NC with a negative bib | Not needed (5) |
| `sicard_alt` | Made accessible | Never stored (6) |
| Teams | Only `is_nc`; team results reset but untested | Details and results, both tested (7) |
| `db_id` | Filled only when missing; a row with another `db_id` corrects nothing | Corrected (8) |
| Bib moved within one upload | `reindexParticipant()` (untested) and first-row claim; right or wrong depending on row order | No extra code, right in both orders (9) |
| Same bib twice | First row wins | Not handled (10) |

## Left for later

- A radio after a download still overwrites what it sends, e.g. a downloaded MP becomes OK. This bug was already on `main` and isn't part of these issues. Commit `49e8d5e5` fixes it by ignoring the radio for a downloaded runner; it needs its own issue and branch.
- The removed-from-ranking case suggested in #86 needs no test here (5); answer it on the issue.
