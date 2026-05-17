# GoalPilot — Content Planning Sheet
**Design Theme:** Atomberg | **Version:** 1.0 | **Date:** May 17, 2026 | **Content Manager:** Sarvesh

---

## Summary

| Metric | Value |
|---|---|
| Total Pages | 8 |
| In Progress | 3 |
| Planned | 5 |
| Theme Modes | 2 (Light & Dark) |

---

## Page Content Inventory

| Page | Route | Description | Key Content Elements | Primary CTA | Priority | Status |
|---|---|---|---|---|---|---|
| Landing | `/` | Hero intro, value proposition, social proof | Hero headline, Sub-headline, CTA button, Feature highlights, Testimonials | Get Started Free | 🔴 High | 🔵 In Progress |
| Dashboard | `/dashboard` | Central hub — goals overview, progress stats, quick actions | Greeting banner, Active goals, Progress rings, Streak counter, Quick add | Add New Goal | 🔴 High | 🔵 In Progress |
| My Goals | `/goals` | Full list of goals, filters, categories, progress view | Goal cards, Category filter, Sort options, Completion %, Due dates | Create Goal | 🔴 High | 🔵 In Progress |
| Add / Edit Goal | `/goals/new` | Goal creation form — title, category, milestones, deadline | Goal title, Category picker, Milestone list, Deadline input, Priority toggle | Save Goal | 🔴 High | 🟡 Planned |
| Analytics | `/analytics` | Completion trends, weekly/monthly charts, goal heatmap | Progress charts, Completion rate, Heatmap, Best streak, Category split | Export Report | 🟠 Medium | 🟡 Planned |
| Reminders | `/reminders` | Schedule notifications, recurring check-ins, alerts | Reminder cards, Frequency picker, Time selector, Goal link | Set Reminder | 🟠 Medium | 🟡 Planned |
| Profile | `/profile` | User info, avatar, achievements, account settings | Avatar upload, Name / email, Badges earned, Stats summary | Edit Profile | 🟢 Low | 🟡 Planned |
| Settings | `/settings` | Theme toggle, notifications, account management, privacy | Light/Dark toggle, Notification prefs, Password change, Delete account | Save Preferences | 🟢 Low | 🟡 Planned |

---

## Tone & Voice Guide

| Context | Tone | Example Copy | Avoid |
|---|---|---|---|
| Onboarding | Warm, motivating, clear — make the user feel capable | *"Let's set your first goal. Small steps, big wins."* | "Please fill in all required fields" |
| Empty states | Encouraging, not blank — guide next action | *"No goals yet. Ready to aim for something great?"* | "Nothing here." / "No data found" |
| Error messages | Direct, calm, solution-oriented | *"Something went wrong. Try refreshing — your data is safe."* | "Error 404" / "Unexpected failure" |
| Success states | Celebratory but brief — respect the user's flow | *"Goal saved! You're on track. 🎯"* | Lengthy paragraphs after completion |
| CTA buttons | Action-verb first, specific over generic | *"Start my first goal"* not *"Submit"* | "Click here" / "Submit" / "OK" |

---

## Design System — Atomberg Theme

### Brand Colours

| Colour Name | Hex | Usage |
|---|---|---|
| Primary Amber | `#EF9F27` | CTAs, active states, accents, logo mark |
| Amber Light | `#FAEEDA` | Tags, badge backgrounds, hover fills |
| Amber Deep | `#412402` | Text on amber backgrounds |
| Charcoal | `#1A1A18` | Dark mode background, primary text (light mode) |
| Off-White | `#F1EFE8` | Light mode background, text on dark mode |

### Typography

| Role | Font | Weight | Usage |
|---|---|---|---|
| Display / Headings | Syne | 700 (Bold) | Page titles, section headers, hero text |
| Body / UI | DM Sans | 400 / 500 | Body copy, labels, descriptions, buttons |
| Code / Labels | JetBrains Mono | 400 | Route paths, code snippets, dev labels |

### Light & Dark Mode Tokens

#### ☀️ Light Mode
| Token | Value |
|---|---|
| Page background | `#FFFFFF` |
| Surface | `#F9F8F5` |
| Surface 2 | `#F1EFE8` |
| Accent | `#EF9F27` |
| Text primary | `#1A1A18` |
| Text secondary | `#5F5E5A` |
| Text muted | `#888780` |
| Border | `rgba(0,0,0,0.08)` |

#### 🌙 Dark Mode
| Token | Value |
|---|---|
| Page background | `#111110` |
| Surface | `#1A1A18` |
| Surface 2 | `#222220` |
| Accent | `#EF9F27` |
| Text primary | `#F1EFE8` |
| Text secondary | `#B4B2A9` |
| Text muted | `#888780` |
| Border | `rgba(255,255,255,0.08)` |

---

## Navigation Structure

| Nav Item | Tabler Icon | Visible To | Mobile Placement | Desktop Placement |
|---|---|---|---|---|
| Dashboard | `ti-layout-dashboard` | Logged-in users | Bottom tab bar | Left sidebar |
| My Goals | `ti-target` | Logged-in users | Bottom tab bar | Left sidebar |
| Analytics | `ti-chart-bar` | Logged-in users | Bottom tab bar | Left sidebar |
| Reminders | `ti-bell` | Logged-in users | Bottom tab bar | Left sidebar |
| Profile / Settings | `ti-user-circle` | Logged-in users | More tab (3-dot) | Top-right avatar |
| Theme Toggle | `ti-moon` / `ti-sun` | All users | Settings › Preferences | Top nav icon (persistent) |

---

## Content Governance Notes

- All copy must follow the **Atomberg voice**: bold, clear, tech-forward. Avoid filler words.
- Every screen must have a **defined primary CTA**.
- **Light/Dark mode toggle** must be accessible from every screen.
- Review cadence: **fortnightly** with dev team.
- Last updated: **May 17, 2026** by **Sarvesh**.

---

*GoalPilot © 2026 — Atomberg-themed design language*
