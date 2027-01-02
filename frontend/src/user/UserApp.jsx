import { lazy, Suspense } from "react";
import { Routes, Route, Navigate } from "react-router-dom";
import { SHOW_DETOX } from "../detox/access";
import MyEventsPage from "./pages/MyEventsPage";
import FamilyPage, { SignedConsentPage } from "./pages/FamilyPage";
import UserLayout from "./UserLayout";
import OverviewPage from "./pages/OverviewPage";
import SitScribePage from "./pages/SitScribePage";
import JoinLivePage from "./pages/JoinLivePage";
import JournalPage from "./pages/JournalPage";
import ShareLightPage from "./pages/ShareLightPage";
import AskQuestionPage from "./pages/AskQuestionPage";
import ProfilePage from "./pages/ProfilePage";

const DetoxPage = lazy(() => import("../detox/DetoxPage"));

export default function UserApp() {
  return (
    <Routes>
      <Route element={<UserLayout />}>
        <Route index element={<OverviewPage />} />
        <Route path="sit-scribe" element={<SitScribePage />} />
        <Route path="join-live" element={<JoinLivePage />} />
        <Route path="journal" element={<JournalPage />} />
        <Route path="share" element={<ShareLightPage />} />
        <Route path="ask" element={<AskQuestionPage />} />
        <Route path="circles" element={<Navigate to="/dashboard/ask" replace />} />
        <Route path="events" element={<MyEventsPage />} />
        <Route path="family" element={<FamilyPage />} />
        <Route path="family/consent/:id" element={<SignedConsentPage />} />
        {SHOW_DETOX && <Route path="detox" element={<Suspense fallback={null}><DetoxPage /></Suspense>} />}
        <Route path="profile" element={<ProfilePage />} />
        <Route path="*" element={<Navigate to="/dashboard" replace />} />
      </Route>
    </Routes>
  );
}
