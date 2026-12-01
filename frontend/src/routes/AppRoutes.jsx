import ConsultationRequests from '../pages/ConsultationRequests.jsx'
import ChatConversations from '../pages/ChatConversations.jsx'
import SchoolEntry from '../pages/registrations/SchoolEntry.jsx'
import { Link, Navigate, Route, Routes } from 'react-router-dom'
import PublicLayout from '../layouts/PublicLayout.jsx'
import AdminLayout from '../layouts/AdminLayout.jsx'
import AdminOverview from '../pages/admin/AdminOverview.jsx'
import AdminPlaceholder from '../pages/admin/AdminPlaceholder.jsx'
import BannerManagement from '../pages/admin/BannerManagement.jsx'
import ContentManagement from '../pages/admin/ContentManagement.jsx'
import ContentPageEditor from '../pages/admin/ContentPageEditor.jsx'
import AboutPageEditor from '../pages/admin/AboutPageEditor.jsx'
import PublicAbout from '../pages/public/PublicAbout.jsx'
import ServiceManagement from '../pages/admin/ServiceManagement.jsx'
import NewsManagement from '../pages/admin/NewsManagement.jsx'
import SchoolList from '../pages/admin/SchoolList.jsx'
import SchoolEditor from '../pages/admin/SchoolEditor.jsx'
import ProgramList from '../pages/admin/ProgramList.jsx'
import ProgramEditor from '../pages/admin/ProgramEditor.jsx'
import RegionManagement from '../pages/admin/RegionManagement.jsx'
import IndustryManagement from '../pages/admin/IndustryManagement.jsx'
import EmployeeList from '../pages/admin/EmployeeList.jsx'
import EmployeeEditor from '../pages/admin/EmployeeEditor.jsx'
import StudentList from '../pages/admin/StudentList.jsx'
import StudentEditor from '../pages/admin/StudentEditor.jsx'
import StudentDetail from '../pages/admin/StudentDetail.jsx'
import AssignedStudentDetail from '../pages/staff/AssignedStudentDetail.jsx'
import HoSoDanhSach from '../pages/admin/HoSoDanhSach.jsx'
import HoSoChinhSua from '../pages/admin/HoSoChinhSua.jsx'
import HoSoChiTiet from '../pages/admin/HoSoChiTiet.jsx'
import CongNoThanhToan from '../pages/admin/CongNoThanhToan.jsx'
import { adminSections } from './adminSections.js'
import Home from '../pages/Home.jsx'
import PublicSchoolList from '../pages/public/PublicSchoolList.jsx'
import PublicSchoolDetail from '../pages/public/PublicSchoolDetail.jsx'
import PublicSchoolCompare from '../pages/public/PublicSchoolCompare.jsx'
import Login from '../pages/Login.jsx'
import Register from '../pages/Register.jsx'
import Dashboard from '../pages/Dashboard.jsx'
import Notifications from '../pages/Notifications.jsx'
import StudentProfile from '../pages/student/StudentProfile.jsx'
import HoSoDangKy from '../pages/registrations/HoSoDangKy.jsx'
import HoSoTienDo from '../pages/timeline/HoSoTienDo.jsx'
import PublicContact from '../pages/public/PublicContact.jsx'
import PublicServiceList from '../pages/public/PublicServiceList.jsx'
import PublicServiceDetail from '../pages/public/PublicServiceDetail.jsx'
import PublicNewsList from '../pages/public/PublicNewsList.jsx'
import PublicNewsDetail from '../pages/public/PublicNewsDetail.jsx'
import ProtectedRoute from './ProtectedRoute.jsx'

export default function AppRoutes() {
  return (
    <Routes>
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
    </Routes>
  )
}
