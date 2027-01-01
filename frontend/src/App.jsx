import { BrowserRouter, Routes, useLocation, Route, Navigate } from "react-router-dom";
import SiteHomePage from "./site/pages/HomePage";
import CmsPage from "./site/pages/CmsPage";
import AboutPage from "./site/pages/AboutPage";
import MissionPage from "./site/pages/MissionPage";
import MeditationPage from "./site/pages/MeditationPage";
import WisdomPage from "./site/pages/WisdomPage";
import WellnessPage from "./site/pages/WellnessPage";
import EventsPage from "./site/pages/EventsPage";
import VolunteerPage from "./site/pages/VolunteerPage";
import PrivacyPage from "./site/pages/PrivacyPage";
import DonatePage from "./site/pages/DonatePage";
import JoinPage from "./pages/JoinPage";
import RegisterPage from "./pages/RegisterPage";
import KidsPage from "./kids/KidsPage";
import KidsRegisterPage from "./kids/KidsRegisterPage";
import GrievancePage from "./kids/GrievancePage";
import MitraPage from "./mitra/MitraPage";
import CityPage from "./hosting/CityPage";
import EventPage from "./hosting/EventPage";
import TodayPage from "./today/TodayPage";
import AuthCallbackPage from "./pages/AuthCallbackPage";
import AdminApp from "./admin/AdminApp";
import UserApp from "./user/UserApp";
import AskPage from "./pages/AskPage";
import AskPosterPage from "./pages/AskPosterPage";
import AskZoomPage from "./pages/AskZoomPage";
import SupportDeskPage from "./support/SupportDeskPage";
import MyQuestionsPage from "./support-member/MyQuestionsPage";
import MaintenanceGate from "./components/MaintenanceGate";
import { MemberAuthProvider, useMemberAuth } from "./auth/MemberAuthContext";
import { LanguageProvider } from "./lib/LanguageContext";

function MemberGate({ children }) {
  const { user, loading } = useMemberAuth();
  const { pathname } = useLocation();

  if (loading) {
    return (
      <div className="flex min-h-dvh items-center justify-center bg-[var(--color-bg)] text-[var(--color-muted)]">
        Loading…
      </div>
    );
  }

  if (!user) {
    // A shared link such as /dashboard/events opens again after sign-in (AuthCallbackPage).
    try {
      if (pathname !== "/dashboard") sessionStorage.setItem("gaw_after_signin", pathname);
    } catch {
      /* storage blocked: they land on the dashboard */
    }
    return <Navigate to="/join" replace />;
  }

  return children;
}

function App() {
  return (
    // basename follows vite.config's `base` — one setting drives assets and routing
    // ('/staging/goldenage/' on team staging, '/staging/preview/' on preview, '/' in production).
    <BrowserRouter basename={import.meta.env.BASE_URL}>
      <LanguageProvider>
        <MemberAuthProvider>
          <Routes>
            <Route path="/admin/*" element={<AdminApp />} />

            <Route path="/join" element={<JoinPage />} />
            <Route path="/register/:slug" element={<RegisterPage />} />
            {/* Kids Meditation Circle (USA, online): program page + parent registration with signed consent. */}
            <Route path="/kids" element={<KidsPage />} />
            <Route path="/kids/register" element={<KidsRegisterPage />} />
            {/* Grievance cell: read only by the grievance chief (support desk). */}
            <Route path="/grievance" element={<GrievancePage />} />
            <Route path="/auth/callback" element={<AuthCallbackPage />} />
            {/* Dhyana Mitra: answers from Sir's talks in the asker's language; /s/:token opens a passed-on teaching. */}
            <Route path="/mitra" element={<MitraPage />} />
            <Route path="/mitra/s/:token" element={<MitraPage />} />
            <Route path="/mitra/a/:code" element={<MitraPage />} />

            {/* An approved event held by a volunteer. */}
            <Route path="/city/:slug" element={<CityPage />} />
            <Route path="/event/:slug" element={<EventPage />} />
            {/* The 2027 calendar on a phone: date, sutra, next session, add to calendar. QR target on the printed calendar. */}
            {/* Test site only until the owner approves it for the main site. */}
            {import.meta.env.BASE_URL.includes("/staging/") && <Route path="/today" element={<TodayPage />} />}

            {/* Ask a question — QR target, no login. Poster / Zoom slide carry the QR. */}
            <Route path="/ask" element={<AskPage />} />
            <Route path="/ask/poster" element={<AskPosterPage />} />
            <Route path="/ask/zoom" element={<AskZoomPage />} />

            {/* Member follows their support questions (ticket emails link to /support/my?ticket=ID). */}
            <Route path="/support/my" element={<MyQuestionsPage />} />

            {/* Staff support desk (core: phone + PIN; volunteers: Google). Exact paths so /support/my stays separate. */}
            <Route path="/support" element={<SupportDeskPage />} />
            <Route path="/desk" element={<Navigate to="/support" replace />} />
            <Route path="/support/ticket/:id" element={<SupportDeskPage />} />

            <Route
              path="/dashboard/*"
              element={
                <MemberGate>
                  <UserApp />
                </MemberGate>
              }
            />

            {/* Public site (design_handoff_home_bodhi_tree): Bodhi Tree home + sub-pages. */}
            {[
              ["/", SiteHomePage],
              ["/about", AboutPage],
              ["/mission", MissionPage],
              ["/meditation", MeditationPage],
              ["/wisdom", WisdomPage],
              ["/wellness", WellnessPage],
              ["/events", EventsPage],
              ["/volunteer", VolunteerPage],
              ["/privacy", PrivacyPage],
              ["/donate", DonatePage],
            ].map(([path, Page]) => (
              <Route
                key={path}
                path={path}
                element={
                  <MaintenanceGate>
                    <Page />
                  </MaintenanceGate>
                }
              />
            ))}
            {/* The previous site's /contact page is gone; member support is the contact page now. */}
            <Route path="/contact" element={<Navigate to="/ask" replace />} />
            {/* Pages built in Admin → CMS → Pages, in the site design. */}
            <Route
              path="/:slug"
              element={
                <MaintenanceGate>
                  <CmsPage />
                </MaintenanceGate>
              }
            />
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </MemberAuthProvider>
      </LanguageProvider>
    </BrowserRouter>
  );
}

export default App;
