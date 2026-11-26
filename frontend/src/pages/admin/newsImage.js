export async function checkNewsImage(file) {
 if (!['image/jpeg','image/png','image/webp'].includes(file.type) || !/\.(jpe?g|png|webp)$/i.test(file.name)) throw new Error('Chỉ nhận ảnh JPG, PNG hoặc WebP.')
 if (file.size>4*1024*1024) throw new Error('Mỗi ảnh tối đa 4 MB.')
 const bitmap=await createImageBitmap(file).catch(()=>{throw new Error('Tệp ảnh không hợp lệ.')})
 const tooLarge=bitmap.width>6000 || bitmap.height>6000;bitmap.close()
 if(tooLarge)throw new Error('Mỗi chiều ảnh tối đa 6000 px.')
}
