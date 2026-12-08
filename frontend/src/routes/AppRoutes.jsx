import { lazy, Suspense, useState } from 'react'
import { Link, Route, Routes, createRoutesFromElements, matchRoutes } from 'react-router-dom'
import PublicLayout from '../layouts/PublicLayout.jsx'
import AdminLayout from '../layouts/AdminLayout.jsx'
import { adminSections } from './adminSections.js'
import ProtectedRoute from './ProtectedRoute.jsx'

const ConsultationRequests = lazyPage(() => import('../pages/ConsultationRequests.jsx'))
const ChatConversations = lazyPage(() => import('../pages/ChatConversations.jsx'))
const SchoolEntry = lazyPage(() => import('../pages/registrations/SchoolEntry.jsx'))
const AdminOverview = lazyPage(() => import('../pages/admin/AdminOverview.jsx'))
const AdminPlaceholder = lazyPage(() => import('../pages/admin/AdminPlaceholder.jsx'))
const BannerManagement = lazyPage(() => import('../pages/admin/BannerManagement.jsx'))
const ContentManagement = lazyPage(() => import('../pages/admin/ContentManagement.jsx'))
const ContentPageEditor = lazyPage(() => import('../pages/admin/ContentPageEditor.jsx'))
const AboutPageEditor = lazyPage(() => import('../pages/admin/AboutPageEditor.jsx'))
const PublicAbout = lazyPage(() => import('../pages/public/PublicAbout.jsx'))
const ServiceManagement = lazyPage(() => import('../pages/admin/ServiceManagement.jsx'))
const NewsManagement = lazyPage(() => import('../pages/admin/NewsManagement.jsx'))
const SchoolList = lazyPage(() => import('../pages/admin/SchoolList.jsx'))
const SchoolEditor = lazyPage(() => import('../pages/admin/SchoolEditor.jsx'))
const ProgramList = lazyPage(() => import('../pages/admin/ProgramList.jsx'))
const ProgramEditor = lazyPage(() => import('../pages/admin/ProgramEditor.jsx'))
const RegionManagement = lazyPage(() => import('../pages/admin/RegionManagement.jsx'))
const IndustryManagement = lazyPage(() => import('../pages/admin/IndustryManagement.jsx'))
const EmployeeList = lazyPage(() => import('../pages/admin/EmployeeList.jsx'))
const EmployeeEditor = lazyPage(() => import('../pages/admin/EmployeeEditor.jsx'))
const StudentList = lazyPage(() => import('../pages/admin/StudentList.jsx'))
const StudentEditor = lazyPage(() => import('../pages/admin/StudentEditor.jsx'))
const StudentDetail = lazyPage(() => import('../pages/admin/StudentDetail.jsx'))
const AssignedStudentDetail = lazyPage(() => import('../pages/staff/AssignedStudentDetail.jsx'))
const HoSoDanhSach = lazyPage(() => import('../pages/admin/HoSoDanhSach.jsx'))
const HoSoChinhSua = lazyPage(() => import('../pages/admin/HoSoChinhSua.jsx'))
const HoSoChiTiet = lazyPage(() => import('../pages/admin/HoSoChiTiet.jsx'))
const CongNoThanhToan = lazyPage(() => import('../pages/admin/CongNoThanhToan.jsx'))
const Home = lazyPage(() => import('../pages/Home.jsx'))
const PublicSchoolList = lazyPage(() => import('../pages/public/PublicSchoolList.jsx'))
const PublicSchoolDetail = lazyPage(() => import('../pages/public/PublicSchoolDetail.jsx'))
const PublicSchoolCompare = lazyPage(() => import('../pages/public/PublicSchoolCompare.jsx'))
const Login = lazyPage(() => import('../pages/Login.jsx'))
const ForgotPassword = lazyPage(() => import('../pages/ForgotPassword.jsx'))
const Register = lazyPage(() => import('../pages/Register.jsx'))
const Dashboard = lazyPage(() => import('../pages/Dashboard.jsx'))
const Notifications = lazyPage(() => import('../pages/Notifications.jsx'))
const StudentProfile = lazyPage(() => import('../pages/student/StudentProfile.jsx'))
const HoSoDangKy = lazyPage(() => import('../pages/registrations/HoSoDangKy.jsx'))
const HoSoTienDo = lazyPage(() => import('../pages/timeline/HoSoTienDo.jsx'))
const PublicContact = lazyPage(() => import('../pages/public/PublicContact.jsx'))
const PublicServiceList = lazyPage(() => import('../pages/public/PublicServiceList.jsx'))
const PublicServiceDetail = lazyPage(() => import('../pages/public/PublicServiceDetail.jsx'))
const PublicNewsList = lazyPage(() => import('../pages/public/PublicNewsList.jsx'))
const PublicNewsDetail = lazyPage(() => import('../pages/public/PublicNewsDetail.jsx'))

// Keep the surrounding layout mounted while only the requested page loads.
function lazyPage(load) {
  let pending, loaded
  const preload = () => pending ??= load().then(module => { loaded = module.default; return module })
  const Page = lazy(preload)
  function DeferredPage(props) {
    const [Component] = useState(() => loaded || Page)
    return <Suspense fallback={<p className="text-muted py-3" role="status">Đang tải…</p>}><Component {...props}/></Suspense>
  }
  DeferredPage.preload = preload
  return DeferredPage
}

const pages = <>
      <Route element={<ProtectedRoute role="ADMIN" />}>
        <Route path="admin" element={<AdminLayout />}>
          <Route index element={<AdminOverview />} />
          <Route path="thong-bao" element={<Notifications />} />
          {adminSections.filter(({ path }) => path && !['noi-dung', 'truong-chuong-trinh', 'nhan-vien', 'hoc-sinh', 'ho-so', 'cong-no', 'hoi-thoai', 'yeu-cau-tu-van'].includes(path)).map(({ path, title, icon }) => <Route key={path} path={path} element={<AdminPlaceholder title={title} icon={icon} />} />)}
          <Route path="yeu-cau-tu-van" element={<ConsultationRequests />} />
          <Route path="hoi-thoai" element={<ChatConversations />} />
          <Route path="cong-no" element={<CongNoThanhToan />} />
          <Route path="ho-so" element={<HoSoDanhSach />} />
          <Route path="ho-so/them" element={<HoSoChinhSua />} />
          <Route path="ho-so/:id" element={<HoSoChiTiet />} />
          <Route path="ho-so/:id/sua" element={<HoSoChinhSua />} />
          <Route path="hoc-sinh" element={<StudentList />} />
          <Route path="hoc-sinh/them" element={<StudentEditor />} />
          <Route path="hoc-sinh/:id" element={<StudentDetail />} />
          <Route path="hoc-sinh/:id/sua" element={<StudentEditor />} />
          <Route path="nhan-vien" element={<EmployeeList />} />
          <Route path="nhan-vien/them" element={<EmployeeEditor />} />
          <Route path="nhan-vien/:id/sua" element={<EmployeeEditor />} />
          <Route path="truong-chuong-trinh" element={<SchoolList />} />
          <Route path="truong-chuong-trinh/nganh-hoc" element={<IndustryManagement />} />
          <Route path="truong-chuong-trinh/khu-vuc" element={<RegionManagement />} />
          <Route path="truong-chuong-trinh/them" element={<SchoolEditor />} />
          <Route path="truong-chuong-trinh/:id/sua" element={<SchoolEditor />} />
          <Route path="truong-chuong-trinh/:truongId/chuong-trinh" element={<ProgramList />} />
          <Route path="truong-chuong-trinh/:truongId/chuong-trinh/them" element={<ProgramEditor />} />
          <Route path="truong-chuong-trinh/:truongId/chuong-trinh/:id/sua" element={<ProgramEditor />} />
          <Route path="noi-dung" element={<ContentManagement />} />
          <Route path="noi-dung/banner" element={<BannerManagement />} />
          <Route path="noi-dung/gioi-thieu" element={<AboutPageEditor />} />
          <Route path="noi-dung/lien-he" element={<ContentPageEditor code="LIEN_HE" />} />
          <Route path="noi-dung/dich-vu" element={<ServiceManagement />} />
          <Route path="noi-dung/tin-tuc" element={<NewsManagement />} />
          <Route path="*" element={<AdminPlaceholder title="Không tìm thấy trang" notFound />} />
        </Route>
      </Route>
      <Route element={<PublicLayout />}>
        <Route index element={<Home />} />
        <Route path="gioi-thieu" element={<PublicAbout />} />
        <Route path="dang-nhap" element={<Login />} />
        <Route path="quen-mat-khau" element={<ForgotPassword />} />
        <Route path="dang-ky" element={<Register />} />
        <Route path="truong-hoc" element={<PublicSchoolList />} />
        <Route path="truong-hoc/:id" element={<PublicSchoolDetail />} />
        <Route path="so-sanh-truong" element={<PublicSchoolCompare />} />
        <Route path="dich-vu" element={<PublicServiceList />} />
        <Route path="dich-vu/:slug" element={<PublicServiceDetail />} />
        <Route path="tin-tuc" element={<PublicNewsList />} />
        <Route path="tin-tuc/:slug" element={<PublicNewsDetail />} />
        <Route path="lien-he" element={<PublicContact />} />

        <Route element={<ProtectedRoute role="STAFF" />}>
          <Route path="staff/ho-so/:id/hoc-sinh" element={<AssignedStudentDetail />} />
          <Route path="staff" element={<Dashboard />} />
          <Route path="staff/yeu-cau-tu-van" element={<ConsultationRequests />} />
          <Route path="staff/hoi-thoai" element={<ChatConversations />} />
          <Route path="staff/thong-bao" element={<Notifications />} />
          <Route path="staff/tien-do" element={<HoSoTienDo />} />
          <Route path="staff/ho-so/:id/tien-do" element={<HoSoTienDo />} />
          <Route path="staff/dang-ky-truong" element={<SchoolEntry />} />
          <Route path="staff/ho-so/:id/dang-ky-truong" element={<SchoolEntry />} />
          <Route path="staff/giay-to" element={<HoSoDangKy giayTo />} />
          <Route path="staff/ho-so/:id/giay-to" element={<HoSoDangKy giayTo />} />
        </Route>
        <Route element={<ProtectedRoute role="STUDENT" />}>
          <Route path="hoc-sinh" element={<StudentProfile />} />
          <Route path="hoc-sinh/thong-bao" element={<Notifications />} />
          <Route path="hoc-sinh/tien-do" element={<HoSoTienDo />} />
          <Route path="hoc-sinh/ho-so/:id/tien-do" element={<HoSoTienDo />} />
          <Route path="hoc-sinh/dang-ky-truong" element={<SchoolEntry />} />
          <Route path="hoc-sinh/ho-so/:id/dang-ky-truong" element={<SchoolEntry />} />
          <Route path="hoc-sinh/giay-to" element={<HoSoDangKy giayTo />} />
          <Route path="hoc-sinh/ho-so/:id/giay-to" element={<HoSoDangKy giayTo />} />
        </Route>

        <Route path="*" element={
          <section className="container state-page">
            <p className="eyebrow">404</p>
            <h1>Không tìm thấy trang</h1>
            <p className="text-muted">Đường dẫn này không tồn tại hoặc đã thay đổi.</p>
            <Link to="/" className="btn btn-primary">Về trang chủ</Link>
          </section>
        } />
      </Route>
    </>

export default function AppRoutes() { return <Routes>{pages}</Routes> }
// Preload just the initial URL to avoid a Suspense fallback delay on first render.
// Route protection and all data fetching still run through the normal components.
AppRoutes.preload = location => Promise.all((matchRoutes(createRoutesFromElements(pages), location) || [])
  .map(({ route }) => route.element?.type?.preload?.()))
