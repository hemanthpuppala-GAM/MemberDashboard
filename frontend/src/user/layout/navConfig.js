import { Sun, Play, Radio, PenLine, Heart, MessageCircleQuestion, UserRound, Inbox, Baby, CalendarPlus } from "lucide-react";

export const NAV = [
  { to: "/dashboard", end: true, icon: Sun, label: "Overview" },
  { to: "/dashboard/sit-scribe", icon: Play, label: "Sit & Scribe" },
  { to: "/dashboard/join-live", icon: Radio, label: "Join live" },
  { to: "/dashboard/journal", icon: PenLine, label: "Journal" },
  { to: "/dashboard/share", icon: Heart, label: "Share the light" },
  { to: "/dashboard/ask", icon: MessageCircleQuestion, label: "Ask a question" },
  { to: "/support/my", icon: Inbox, label: "My questions" },
  { to: "/dashboard/events", icon: CalendarPlus, label: "My events", volunteersOnly: true },
  { to: "/dashboard/family", icon: Baby, label: "My family" },
  { to: "/dashboard/profile", icon: UserRound, label: "Profile" },
];
