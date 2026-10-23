// Editorial Home copy, summarized from the official HP website.
// Keep provenance and validity separate from presentation for a future Admin editor.
export const homeContent = {
  source: { url: 'https://www.trungtamduhochp.com/', reviewedOn: '2026-10-19' },
  features: { news: false }, // Re-enable both Home rendering and its public news request when ready.
  reasons: [
    { id: 'direction', title: 'Lộ trình theo bạn', text: 'Tư vấn theo học lực, tài chính và mục tiêu của từng học viên.' },
    { id: 'connection', title: 'Đồng hành ở hai đầu', text: 'Hỗ trợ hồ sơ tại Việt Nam và các thủ tục khi sang Hàn Quốc.' },
    { id: 'language', title: 'Chuẩn bị từ tiếng Hàn', text: 'Học ngôn ngữ, luyện TOPIK và rèn kỹ năng phỏng vấn.' },
  ],
  programs: [
    { id: 'language', code: 'D4-1', label: 'NỀN TẢNG NGÔN NGỮ', title: 'Du học tiếng Hàn', text: 'Học tiếng Hàn trước khi tiếp tục lên chuyên ngành.', motif: '한국어', note: 'Bắt đầu từ ngôn ngữ' },
    { id: 'major', code: 'D2', label: 'ĐỊNH HƯỚNG CHUYÊN MÔN', title: 'Cao đẳng · Đại học', text: 'Theo học chuyên ngành tại trường cao đẳng, đại học Hàn Quốc.', motif: '전공', note: 'Phát triển hướng đi riêng' },
    { id: 'master', code: 'THẠC SĨ', label: 'SAU ĐẠI HỌC', title: 'Học tập chuyên sâu', text: 'Tìm hiểu chương trình thạc sĩ tại các đại học Hàn Quốc.', motif: '석사', note: 'Tiếp nối hành trình học tập' },
  ],
  scholarships: {
    validity: 'unconfirmed',
    // Text and arrangement follow the official HP section and the supplied reference screenshot.
    items: [
      { id: 'language', title: 'TẶNG KHÓA TIẾNG HÀN', before: 'Tặng khóa tiếng Hàn trọn gói gồm bài giảng online/offline, giáo trình soạn thảo riêng, tài liệu luyện thi TOPIK chọn lọc và luyện phỏng vấn với ĐSQ/Trường' },
      { id: 'friend', title: 'RỦ BẠN CÙNG BAY TẶNG 05 TRIỆU ĐỒNG /BẠN', before: 'Khi rủ bạn cùng đăng ký du học tại Trung Tâm HP, được tặng ngay ', amount: '5.000.000 VNĐ/bạn', after: '.' },
      { id: 'topik', title: 'HỌC BỔNG TOPIK TỚI 03 TRIỆU ĐỒNG', before: 'Khi thi đỗ Topik 1-4, bạn sẽ nhận được học bổng tiền mặt từ Trung Tâm lên tới ', amount: '3.000.000 VNĐ' },
      { id: 'registration', title: 'HỌC BỔNG 05 TRIỆU ĐỒNG', before: 'Nhận ngay học bổng ', amount: '5.000.000 VNĐ', after: ' khi đăng ký du học trực tiếp tại Trung Tâm HP' },
      { id: 'gpa', title: 'HỌC BỔNG GPA 3 TRIỆU ĐỒNG', before: 'GPA 3 năm lớn hơn 7.5 bạn sẽ được tặng ngay học bổng trị giá tới ', amount: '3.000.000 VNĐ' },
      { id: 'flight', title: 'TẶNG VÉ MÁY BAY TỚI HÀN QUỐC', before: 'Tặng ngay vé máy bay tới Hàn Quốc cho các bạn học sinh đăng ký du học. Hỗ trợ đưa-đón trực tiếp tại Hàn Quốc!' },
    ],
    notice: 'Website HP có giới thiệu các chương trình hỗ trợ. Chưa xác minh được thời hạn và điều kiện hiện hành; vui lòng liên hệ HP để cập nhật trước khi đăng ký.',
  },
  korean: {
    formats: ['Trực tuyến', 'Tại trung tâm'],
    skills: ['Nghe', 'Nói', 'Đọc', 'Viết'],
    courses: [
      { title: 'Tiếng Hàn từ cơ bản', text: 'Rèn luyện bốn kỹ năng ngôn ngữ.' },
      { title: 'TOPIK & phỏng vấn', text: 'Ôn TOPIK, luyện phỏng vấn với giáo viên.' },
    ],
  },
}
