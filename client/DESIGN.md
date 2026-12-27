---
name: ENJ eLMS
description: The online learning system of ENJ Universal Skills Development Institute, Inc.
colors:
  primary: "#3D7031"
  primary-dark: "#325A29"
  primary-tint: "#DFECD8"
  secondary: "#0C2B4B"
  secondary-deep: "#081E36"
  secondary-text: "#163B61"
  secondary-line: "#CFE0EE"
  field-line: "#5F86AC"
  accent: "#F6B91A"
  page: "#F3F6F8"
  danger: "#B42318"
  danger-light: "#FEF1F0"
typography:
  display:
    fontFamily: "Poppins, ui-sans-serif, system-ui, sans-serif"
    fontSize: "2.75rem"
    fontWeight: 600
    lineHeight: 1.25
  headline:
    fontFamily: "Poppins, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: 1.375
  body:
    fontFamily: "Poppins, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.625
  label:
    fontFamily: "Poppins, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 500
rounded:
  lg: "8px"
  3xl: "24px"
  full: "9999px"
spacing:
  header: "70px"
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "#FFFFFF"
    rounded: "{rounded.full}"
    padding: "10px 28px"
  button-primary-hover:
    backgroundColor: "{colors.primary-dark}"
  button-dark:
    backgroundColor: "{colors.secondary}"
    textColor: "#FFFFFF"
    rounded: "{rounded.full}"
    padding: "10px 28px"
  button-light:
    backgroundColor: "#FFFFFF"
    textColor: "{colors.secondary}"
    rounded: "{rounded.full}"
    padding: "10px 28px"
  input:
    backgroundColor: "#FFFFFF"
    textColor: "{colors.secondary-deep}"
    rounded: "{rounded.lg}"
    height: "44px"
---

# Design System: ENJ eLMS

## Overview

A familiar school portal in ENJ's own colors. The page structure follows the STI eLMS landing page at the owner's request; the branding, copy, photos and illustrations are ENJ's own or free to use.

All colors and fonts live in `tailwind.theme.ts`. Change them there, never inside a component.

**Key Characteristics:**
- Navy, laurel green and gold, taken from the school seal
- Full-width photos with a navy shade behind white text
- Fully rounded buttons
- Flat illustrations built from the seal's gear and book

## Colors

### Primary
- **Laurel Green** (#3D7031): main buttons, focused fields, loading dots.

### Secondary
- **Night Navy** (#0C2B4B): text, the split band, dark buttons, the shade over photos.

### Tertiary
- **Lettering Gold** (#F6B91A): keyboard focus rings and illustration details.

### Neutral
- **Cool Page** (#F3F6F8): the page background. Popups and fields are white.

### Logged-in pages

These have a dark theme (the default) and a light theme, both defined as `appThemes` in `tailwind.theme.ts`. Use `app-bg`, `app-card`, `app-raised`, `app-line`, `app-ink`, `app-muted` and `app-link` there, so both themes keep working. Green marks the current page, tab and day. Gold marks progress, due dates and new notifications.

## Typography

**Font:** Poppins, self-hosted in weights 400, 500 and 600.

- **Display** (600, 2.75rem; 2.25rem on phones): slide headings only.
- **Headline** (600, 1.5rem): section headings.
- **Body** (400, 1rem, line height 1.625): at most 65 characters per line.
- **Label** (500, 0.9375rem): navigation, buttons and field labels.

## Layout

Content sits in an 80rem container with 24px side padding. The header is 70px high and stays at the top. Sections use 64px vertical padding on phones and 88px from 768px up. Breakpoints are Tailwind's defaults.

## Elevation & Depth

Mostly flat. Only the header (`0 1px 6px rgb(12 43 75 / 0.14)`) and the login popup (`0 8px 28px rgb(8 30 54 / 0.28)`) cast a shadow.

## Shapes

Buttons are fully rounded. Popups and fields use 8px corners; large photos and the helpdesk panel use 24px.

## Components

- **Buttons:** `pill-primary` for the main action, `pill-dark` for going back, `pill-light` on photos, `pill-outline` on navy. All are at least 44px high.
- **Fields:** white, 1px blue-grey border, green border and outline on focus. Errors appear above the form in a pale red box.
- **Login popup:** drops in from the top as a small box with three dots, then grows into the panel. With system animations off, it only fades.
- **App shell (logged-in pages):** navy sidebar on the left, top bar with course search, and a right column for the calendar and to-do list. Below 1024px the sidebar becomes a slide-in menu.
- **App cards:** `app-card`, 12px corners, no border or shadow. The filled card color separates them from the page.
- **Sliders:** use `useSlider`. One item per click, 450ms, half that with reduced motion. The featured banner also moves on every 10 seconds and pauses on hover or keyboard focus. Course cards never move by themselves.
- **Sidebar fly-outs:** 30rem wide, `app-card` with an `app-line` border and a shadow. They open on mouse hover. On touch, the link opens the page, which shows the same choices.
- **Slider:** changes every 10 seconds. Stops on hover, on focus and when system animations are off, and always has a pause button.

## Do's and Don'ts

### Do:
- **Do** use the theme colors (`primary`, `secondary`, `accent`, `page`, `danger`).
- **Do** keep white text on photos above the navy shade.
- **Do** give every animation a version for people who turn animations off.

### Don't:
- **Don't** use STI's logo, photos or illustrations.
- **Don't** put white text on gold; it is too hard to read.
- **Don't** show numbers ENJ has not confirmed.
