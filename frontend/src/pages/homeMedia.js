import classroom from '../assets/home/korean-classroom.jpg'
import programLanguage from '../assets/home/program-d4-1.jpg'
import programMajor from '../assets/home/program-d2.jpg'
import programMaster from '../assets/home/program-master.jpg'
import scholarshipStudents from '../assets/home/hp-scholarship-students.jpg'

// Add approved HP photos here: src is a public image URL or /images/... path.
// Leave src empty until a real photo is available; Home hides missing activity photos.
export const homeMedia = {
  // Existing public project photos copied to homepage-only files. Replace each file
  // or its import here; these paths do not affect Services or the source uploads.
  programs: {
    language: { src: programLanguage, alt: 'Sinh viên dưới hàng cây hoa anh đào tại Hàn Quốc', position: 'center 60%' },
    major: { src: programMajor, alt: 'Khuôn viên trường tại Hàn Quốc' },
    master: { src: programMaster, alt: 'Tòa nhà học tập và khuôn viên trường tại Hàn Quốc' },
  },
  scholarships: { src: scholarshipStudents, alt: 'Học viên trong hoạt động trao học bổng tại HP' },
  // Homepage-only classroom image. Replace this local file or import; no Admin field exists yet.
  classroom: { src: classroom, alt: 'Lớp học tiếng Hàn trực tiếp' },
  introduction: { src: '', alt: 'Văn phòng và đội ngũ trung tâm HP', title: 'Không gian HP' },
  moments: [
    { id: 'center', src: '', alt: 'Hoạt động tại trung tâm HP', title: 'Những khoảnh khắc tại HP' },
    { id: 'learning', src: '', alt: 'Hoạt động học tiếng Hàn tại HP', title: 'Cùng học tiếng Hàn' },
    { id: 'connection', src: '', alt: 'Hoạt động kết nối của HP', title: 'Kết nối & đồng hành' },
  ],
}

