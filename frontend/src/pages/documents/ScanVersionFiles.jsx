export default function ScanVersionFiles({ version, getFile }) {
    const parts = version.files?.length ? version.files : [{ index: 0, ten_file_goc: version.ten_file_goc, mime_type: version.mime_type }]
    return <ol className="scan-version-files">{parts.map(part => <li key={part.index}><span title={part.ten_file_goc}>{parts.length > 1 ? 'Trang ' + (part.index + 1) : 'File scan'} · {part.mime_type === 'application/pdf' ? 'PDF' : 'Ảnh'}</span><div className="dk-actions"><button className="btn btn-outline-primary btn-sm" onClick={() => getFile(version, true, version.files ? part : null)}>Xem file</button><button className="btn btn-outline-primary btn-sm" onClick={() => getFile(version, false, version.files ? part : null)}>Tải file</button></div></li>)}</ol>
}
