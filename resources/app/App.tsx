import { lazy, Suspense, type ReactNode } from 'react'
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router'
import { FullPageError, FullPageSpinner } from '@/components/common/States'
import { AppShell } from '@/components/layout/AppShell'
import { hasRole, useAuth } from '@/lib/auth'
import { isNative } from '@/native/platform'

const Login = lazy(() => import('@/pages/auth/Login'))
const Register = lazy(() => import('@/pages/auth/Register'))
const ForgotPassword = lazy(() => import('@/pages/auth/ForgotPassword'))
const ResetPassword = lazy(() => import('@/pages/auth/ResetPassword'))
const VerifyEmail = lazy(() => import('@/pages/auth/VerifyEmail'))
const Home = lazy(() => import('@/pages/Home'))
const Account = lazy(() => import('@/pages/account/Account'))
const Security = lazy(() => import('@/pages/account/Security'))
const Catalog = lazy(() => import('@/pages/catalog/Catalog'))
const CourseView = lazy(() => import('@/pages/catalog/CourseView'))
const MyCourses = lazy(() => import('@/pages/teacher/MyCourses'))
const CourseBuilder = lazy(() => import('@/pages/teacher/CourseBuilder'))
const LessonEditor = lazy(() => import('@/pages/teacher/LessonEditor'))
const LessonPlayer = lazy(() => import('@/pages/learn/LessonPlayer'))
const PdfViewer = lazy(() => import('@/pages/learn/PdfViewer'))
const Subscription = lazy(() => import('@/pages/subscription/Subscription'))
const LiveList = lazy(() => import('@/pages/live/LiveList'))
const LiveDetail = lazy(() => import('@/pages/live/LiveDetail'))
const ScheduleLive = lazy(() => import('@/pages/live/ScheduleLive'))
const Roster = lazy(() => import('@/pages/teacher/Roster'))
const Messages = lazy(() => import('@/pages/messages/Messages'))
const Notifications = lazy(() => import('@/pages/Notifications'))
const NotFound = lazy(() => import('@/pages/NotFound'))

function RequireAuth({ children }: { children: ReactNode }) {
  const { user, loading, failed, retry } = useAuth()
  const location = useLocation()
  if (loading) return <FullPageSpinner />
  if (failed) return <FullPageError onRetry={retry} />
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  return children
}

/** Teachers see their own courses under "My courses"; students see the catalog. */
function CoursesHome() {
  const { user } = useAuth()
  return hasRole(user, 'teacher') ? <MyCourses /> : <Catalog />
}

function TeacherOnly({ children }: { children: ReactNode }) {
  const { user } = useAuth()
  return hasRole(user, 'teacher', 'admin') ? children : <NotFound />
}

function GuestOnly({ children }: { children: ReactNode }) {
  const { user, loading, failed, retry } = useAuth()
  if (loading) return <FullPageSpinner />
  if (failed) return <FullPageError onRetry={retry} />
  if (user) return <Navigate to="/" replace />
  return children
}

/**
 * Routes are stable deep links: /app/courses/{slug}, /app/lessons/{id}, /app/live/{id},
 * /app/messages/{id}. Inside Capacitor the bundle is served from "/", so the basename
 * is empty and the native deep-link handler strips the "/app" prefix.
 */
export default function App() {
  return (
    <BrowserRouter basename={isNative() || import.meta.env.VITE_MOBILE === '1' ? '/' : '/app'}>
      <Suspense fallback={<FullPageSpinner />}>
        <Routes>
          <Route path="/login" element={<GuestOnly><Login /></GuestOnly>} />
          <Route path="/register" element={<GuestOnly><Register /></GuestOnly>} />
          <Route path="/forgot-password" element={<GuestOnly><ForgotPassword /></GuestOnly>} />
          <Route path="/reset-password" element={<ResetPassword />} />
          <Route path="/verify-email" element={<VerifyEmail />} />

          <Route element={<RequireAuth><AppShell /></RequireAuth>}>
            <Route index element={<Home />} />
            <Route path="courses" element={<CoursesHome />} />
            <Route path="catalog" element={<Catalog />} />
            <Route path="courses/:slug" element={<CourseView />} />
            <Route path="lessons/:lessonId" element={<LessonPlayer />} />
            <Route path="lessons/:lessonId/document" element={<PdfViewer />} />
            <Route path="subscription" element={<Subscription />} />
            <Route path="teach/:courseId" element={<TeacherOnly><CourseBuilder /></TeacherOnly>} />
            <Route path="teach/:courseId/lessons/:lessonId" element={<TeacherOnly><LessonEditor /></TeacherOnly>} />
            <Route path="groups/:groupId" element={<TeacherOnly><Roster /></TeacherOnly>} />
            <Route path="live" element={<LiveList />} />
            <Route path="live/new" element={<TeacherOnly><ScheduleLive /></TeacherOnly>} />
            <Route path="live/:id" element={<LiveDetail />} />
            <Route path="live/:id/edit" element={<TeacherOnly><ScheduleLive /></TeacherOnly>} />
            <Route path="messages" element={<Messages />} />
            <Route path="messages/:id" element={<Messages />} />
            <Route path="notifications" element={<Notifications />} />
            <Route path="account" element={<Account />} />
            <Route path="account/security" element={<Security />} />
            <Route path="*" element={<NotFound />} />
          </Route>
        </Routes>
      </Suspense>
    </BrowserRouter>
  )
}
