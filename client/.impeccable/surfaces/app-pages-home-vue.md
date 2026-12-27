---
version: 1
slug: "app-pages-home-vue"
primary_target: "app/pages/home.vue"
related_targets: []
---

# Home (after login)

Scope: `/home`, `/users`, `/resources`. Mode: Operate. Audience: a student checking what to do next. The user tried a "subject list with details" layout and asked for this dashboard back, then asked for each item below.

## Direction contract

- **THESIS:** The familiar school portal dashboard, in ENJ's colors.
- **OWN-WORLD:** Navy sidebar, laurel green for the current item, gold for progress and due dates. Dark by default, light on request.
- **STORY:** Continue the next lesson, see courses and what is due, then manage people and files.
- **FIRST VIEWPORT:** Sidebar left, top bar with search, featured carousel (no "Featured" label), course slider, calendar and to-do on the right.
- **FORM:** seed: none (pinned) "The previous home design".
- **FINISH:** "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"

## Decided by the user

- Both sliders move one item per click, with a visible slide even when Windows animations are off.
- The featured carousel moves on every 10 seconds and pauses while hovered.
- Fly-outs are 30rem wide. Courses: underlined Enrolled/Completed tabs over a photo list. Users and Resources: two columns with icons, last item in a bottom bar.
