import api from '../../api/client.js'
// Reuse the existing authenticated client. Gemini keys remain exclusively on Laravel.
export default api
export function chatError(error) {
  if (error.response?.status === 401) return 'Phiên đăng nhập đã hết hạn. Bạn vui lòng đăng nhập lại.'
  if (error.response?.status === 422) return error.response.data?.message || 'Vui lòng kiểm tra nội dung tin nhắn.'
  return error.response?.data?.message || 'Chưa kết nối được HP. Tin nhắn có thể đang được xử lý; hãy thử lại bằng nút hiện tại.'
}
