// Trang quản lý ca thi. Mỗi mục trong menu là một hàm trả về nội dung, địa chỉ nằm sau dấu #.
'use strict';

const YC = { DANG_KY: 'Đăng ký', HUY_CA: 'Hủy ca', DOI_CA: 'Đổi ca', THAY_THE: 'Thay thế', DOI_CHEO: 'Đổi ca cho nhau' };
const VIEC = { CHUA_LAM: 'Chưa làm', DANG_LAM: 'Đang làm', CHO_PHAN_HOI: 'Chờ phản hồi', DA_HOAN_THANH: 'Đã hoàn thành', TAM_HOAN: 'Tạm hoãn' };
const NHOM = { 'Họp': 'Họp', 'Lịch hẹn': 'Lịch hẹn', 'Báo cáo': 'Báo cáo', Email: 'Email', 'Khác': 'Khác' };
const TT_TIN = { MOI_TIEP_NHAN: ['Mới tiếp nhận', 'lam'], CHO_XAC_MINH: ['Chờ xác minh', 'vang'], DA_XAC_MINH: ['Đã xử lý', 'luc'], DA_HUY: ['Đã bỏ', ''], DA_CAP_NHAT: ['Đã cập nhật', 'lam'] };
const app = $('#app');
let TOI = null;
let CB = [];

// ---------- Công cụ của trang ----------

const di = (d) => { if (location.hash === `#/${d}`) ve(); else location.hash = `#/${d}`; };
async function napCanBo() { CB = await lay('staff'); return CB; }
const tenCb = (c) => `${c.ho_ten} (${c.ma_can_bo})`;
/** Ô chọn cán bộ có gợi ý khi gõ. Giá trị gửi đi là id, trống nếu chưa khớp ai. */
function oCanBo({ k, ten, gt = '', can = true, uuTien = [] }) {
  const an = h('input', { type: 'hidden', name: k, value: gt });
  const ds = [...uuTien, ...CB.filter((c) => c.trang_thai_hoat_dong && !uuTien.some((u) => u.id === c.id))];
  const co = CB.find((c) => c.id === gt);
  const o = h('input', { list: `ds-${k}`, id: `o-${k}`, required: can, autocomplete: 'off', placeholder: 'Gõ tên hoặc mã', value: co ? tenCb(co) : '' });
  const khop = () => {
    const s = o.value.trim().toLowerCase();
    const kq = ds.filter((c) => tenCb(c).toLowerCase() === s || c.ma_can_bo.toLowerCase() === s);
    an.value = kq.length === 1 ? kq[0].id : '';
    o.setCustomValidity(o.value && !an.value ? 'Hãy chọn một người trong danh sách.' : '');
    an.dispatchEvent(new Event('change', { bubbles: true }));
  };
  o.addEventListener('input', khop);
  return h('div.o', h('label', { for: o.id }, ten), o, an, h('datalist', { id: `ds-${k}` }, ds.map((c) => h('option', { value: tenCb(c) }))));
}
const oHe = (gt, them = {}) => ({ k: 'he', ten: 'Hệ', chon: HE, gt, can: true, ...them });
const oKy = (gt, them = {}) => ({ k: 'loai_ky_thi', ten: 'Kỳ thi', chon: KY, gt, can: true, ...them });
const khoaCa = (c) => ({ ngay_thi: c.ngay_thi, ca_thi_ma: c.ca_thi_ma, loai_ky_thi: c.loai_ky_thi, he: c.he, ky_hieu_phu: c.ky_hieu_phu ?? '' });
const moTaCa = (c) => `${thuCua(c.ngay_thi)} ${ngayVn(c.ngay_thi)}, ${khoangGio(c)}`;
/** Nhãn ca, bấm vào thì mở chi tiết ca. */
const nhan = (c) => nhanCa(c, () => hopCa(c));
/** Gửi một thao tác; nếu vướng trùng lịch thì hỏi có bố trí khẩn cấp không. */
async function coKhanCap(lam) {
  try {
    return await lam({});
  } catch (e) {
    if (e.ma !== 'XUNG_DOT') throw e;
    return hoiLyDo('Bố trí khẩn cấp?', (d) => lam({ bo_tri_khan_cap: true, ly_do: d.ly_do }), { nutLuu: 'Vẫn bố trí khẩn cấp', kieu: 'nguy', dau: h('p.luu-y.canh', e.message) });
  }
}
const bang = (cot, dong, lop = '') => h('div.cuon', h('table', { lop }, h('thead', h('tr', cot.map((c) => h('th', c)))), h('tbody', dong)));
const timDon = (ds, q) => { const s = q.toLowerCase(); return ds.filter((c) => `${c.ho_ten} ${c.ma_can_bo} ${c.don_vi_khoa ?? ''} ${c.email ?? ''}`.toLowerCase().includes(s)); };

// ---------- Khung và điều hướng ----------

const MUC = [
  ['tong-quan', 'Tổng quan'], ['thong-bao', 'Thông báo'], ['inbox', 'Tin nhắn'], ['lich', 'Lịch thi'], ['can-thay', 'Cần người thay'],
  ['ghi-nhan', 'Ghi nhận sau ca'], ['thong-ke', 'Thống kê'], ['ghi-chu', 'Ghi chú'], ['can-bo', 'Cán bộ'], ['tai-khoan', 'Tài khoản cán bộ'],
  ['tra-cuu', 'Tra cứu, xuất Excel'], ['nhap', 'Nhập Excel'], ['nhat-ky', 'Nhật ký hoạt động'], ['thiet-lap', 'Thiết lập'], ['huong-dan', 'Hướng dẫn'],
];
const TRANG = {};
let luotVe = 0;

function khung() {
  const menu = h('nav.menu', { id: 'menu', 'aria-label': 'Các mục' }, MUC.map(([k, t]) => h('a', { href: `#/${k}`, 'data-k': k, onclick: () => menu.classList.remove('mo') }, t, h('span.dem', { 'data-dem': k }))));
  thay(app, h('header.dau', h('button.nut-menu', { type: 'button', 'aria-controls': 'menu', onclick: () => menu.classList.toggle('mo') }, 'Mục'), logoTruong(),
    h('div.ten-trang', dauDonVi(), h('h1', 'Quản lý ca thi')), h('div.nguoi', h('span', TOI.ho_ten), nut('Đổi mật khẩu', hopDoiMatKhau, 'nho'), nut('Đăng xuất', dangXuat, 'nho'))),
  h('div.hai-cot', menu, h('main.noi-dung', { id: 'nd', tabindex: '-1' })), chanTrang());
}
function datDem(m) {
  for (const [k, n] of Object.entries(m)) { const e = $(`[data-dem="${k}"]`); if (e) e.textContent = n ? ` ${n}` : ''; }
}
async function ve() {
  const [k, ...ts] = decodeURIComponent(location.hash.replace(/^#\/?/, '')).split('/');
  if (k === 'dat-mat-khau') return veDatMatKhau(ts[0]);
  if (!TOI) return veDangNhap();
  if (!$('#nd')) khung();
  const muc = TRANG[k] ? k : 'tong-quan';
  document.querySelectorAll('.menu a').forEach((a) => (a.dataset.k === muc ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current')));
  const nd = $('#nd');
  const luot = ++luotVe;
  nd.setAttribute('aria-busy', 'true');
  try {
    const x = await TRANG[muc](...ts);
    if (luot !== luotVe) return;
    thay(nd, x);
    document.title = `${MUC.find(([m]) => m === muc)[1]} · Quản lý ca thi`;
  } catch (e) {
    if (e.http === 401 || luot !== luotVe) return;
    console.error(e);
    thay(nd, h('p.luu-y.canh', e instanceof LoiApi ? e.message : 'Trang gặp lỗi.'), nut('Thử lại', ve));
  } finally { if (luot === luotVe) nd.removeAttribute('aria-busy'); }
}
window.addEventListener('hashchange', () => { $('#nd')?.replaceChildren(h('p.dang-tai', 'Đang tải…')); ve(); scrollTo(0, 0); });

function veDangNhap() {
  thay(app, khungNgoai('Quản lý ca thi', formTrang([{ k: 'ten_dang_nhap', ten: 'Tên đăng nhập', can: true, auto: 'username' }, { k: 'mat_khau', ten: 'Mật khẩu', kieu: 'password', can: true, auto: 'current-password' }], 'Đăng nhập', async (d) => {
    const u = await gui('auth/login', d);
    if (u.vai_tro !== 'QUAN_LY') { location.href = `${GOC}can-bo`; return; }
    await batDau();
  }), h('p', h('a', { href: `${GOC}can-bo` }, 'Cán bộ coi thi đăng nhập ở đây'))));
}
function veDatMatKhau(ma) {
  thay(app, khungNgoai('Đặt mật khẩu', formDatMatKhau('Lưu và vào trang', async (d) => { await gui('auth/set-password', { ma, mat_khau_moi: d.mk1 }); history.replaceState(null, '', GOC); await batDau(); })));
}
khiHetPhien = () => { TOI = null; if (!location.hash.startsWith('#/dat-mat-khau')) veDangNhap(); };

// ---------- Tổng quan ----------

TRANG['tong-quan'] = async () => {
  const t = await lay('dashboard/metrics');
  datDem({ 'thong-bao': t.thong_bao.cho, inbox: t.so.chua_xac_minh, 'can-thay': t.can_thay.length, 'ghi-nhan': t.chua_ghi_nhan.length });
  const viec = [];
  if (!t.co_lich) viec.push([h('a', { href: '#/nhap' }, 'Nhập file lịch thi'), ' để bắt đầu một kỳ thi.']);
  else if (!t.co_phan_cong) viec.push([h('a', { href: '#/nhap' }, 'Nhập danh sách đăng ký coi thi'), ' hoặc thêm người ở từng ca trong Lịch thi.']);
  if (!t.co_gio_hanh_chinh) viec.push([h('a', { href: '#/thiet-lap' }, 'Khai khung giờ hành chính'), '. Khi chưa khai, tin hủy ca không được kiểm tra giờ gửi.']);
  if (!t.co_thu) viec.push('Chưa cấu hình hộp thư gửi. Cán bộ chưa đăng ký tài khoản được và thư báo đang nằm chờ.');
  const m = t.han_muc_thu;
  if (m.sap_het) viec.push(`Đã gửi ${m.da_gui} trên ${m.toi_da} thư trong 24 giờ qua. Khi gần hết, thư báo cho cán bộ sẽ chờ để dành lượt cho mã xác nhận, rồi tự gửi khi có lượt lại.`);
  const o = (so, chu, k, kieu = '') => h('a.o-so', { href: `#/${k}`, lop: so ? kieu : '' }, h('strong', so), h('span', chu));
  const khoi = (ten, ds, dong, k) => ds.length > 0 && the(h('h2', ten, ` (${ds.length})`), h('ul.ds-gon', ds.slice(0, 8).map((x) => h('li', dong(x)))), k && h('a', { href: `#/${k}` }, 'Xem tất cả'));
  return [viec.length > 0 && the(h('h2', 'Cần lưu ý'), h('ul', viec.map((v) => h('li', v)))),
    h('div.luoi-so', o(t.thong_bao.cho, 'Thông báo đang chờ', 'thong-bao', 'canh'), o(t.so.chua_xac_minh, 'Tin chưa xử lý', 'inbox', 'canh'), o(t.can_thay.length, 'Vị trí cần người thay', 'can-thay', 'gap'),
      o(t.qua_ghi_chu.length, 'Ghi chú quá hạn', 'ghi-chu', 'gap'), o(t.chua_ghi_nhan.length, 'Ca chưa ghi nhận', 'ghi-nhan'), o(t.can_xem_lai.length, 'Phân công cần xem lại', 'tong-quan', 'canh')),
    khoi('Cần người thay', t.can_thay, (v) => [nhan(v), ' ', v.gap && huyHieu('Gấp', 'do'), ` ${v.ten_roi} ${v.ly_do === 'HUY_CA' ? 'xin hủy' : 'đã đổi ca'} · ${moTaCa(v)} `, h('a', { href: `#/can-thay/${v.id}` }, 'Tìm người thay')], 'can-thay'),
    khoi('Phân công cần xem lại vì lịch thi đổi', t.can_xem_lai, (p) => [nhan(p), ` ${tenCb(p)}: ${p.ly_do_xem_lai} `, nut('Xử lý', () => hopPhanCong(p.id), 'nho')]),
    khoi('Ca thi trong 24 giờ tới', t.sap_ca, (c) => [nhan(c), ` ${moTaCa(c)} · ${c.so_nguoi} người`], 'lich'),
    khoi('Ghi chú trong 24 giờ tới', t.sap_ghi_chu, dongGhiChuGon, 'ghi-chu'), khoi('Ghi chú quá hạn', t.qua_ghi_chu, dongGhiChuGon, 'ghi-chu'),
    khoi('Ca nên có người dự phòng', t.nen_du_phong, (c) => [nhan(c), ` ${moTaCa(c)}. `, c.vi.join('. ')]),
    khoi('Ca đã thi, chưa ghi nhận', t.chua_ghi_nhan, (c) => [nhan(c), ` ${moTaCa(c)} · còn ${c.chua_ghi} người`], 'ghi-nhan'), chuGiai()];
};
const dongGhiChuGon = (g) => [g.tieu_de, ` · ${lucVn(g.moc)}`, g.nhan === 'QUA_HAN' && [' ', huyHieu('Quá hạn', 'do')]];

// ---------- Thông báo ----------

const TT_TB = { CHO: ['Chờ duyệt', 'vang'], CHAP_NHAN: ['Đã chấp nhận', 'luc'], KHONG_NHAN: ['Đã từ chối', 'do'], DA_RUT: ['Cán bộ đã rút', ''], KHOA: ['Tài khoản đã khóa', ''], THU_LOI: ['Thư chưa gửi được', 'do'], XONG: ['Xong', ''] };
const LOAI_TB = { HUY_CA: 'Xin hủy ca', DANG_KY: 'Đăng ký coi thêm', TAI_KHOAN: 'Nhận diện cán bộ', THU_LOI: 'Thư lỗi' };
TRANG['thong-bao'] = async () => {
  const d = await lay('notifications');
  datDem({ 'thong-bao': d.CHO.length });
  const lam = async (viec, chu) => { await viec(); if (chu) bao(chu); await ve(); };
  const thu = (t) => t && h('p.phu', `Thư đến ${t.den}: ${{ CHO: 'đang chờ gửi', DA_GUI: `đã gửi ${lucVn(t.gui_luc)}`, LOI: `chưa gửi được (${t.loi})` }[t.trang_thai]} `, t.trang_thai === 'LOI' && nut('Gửi lại thư', () => lam(() => gui(`mails/${t.id}/resend`), 'Đang gửi lại.'), 'nho'));
  const muc = (m) => {
    const yc = m.loai === 'HUY_CA' || m.loai === 'DANG_KY';
    return h('li.the', h('div.dau-ca', h('label.o-tich', h('input', { type: 'checkbox', checked: !!m.da_xem_luc, onchange: (e) => chay(e.target, () => lam(() => sua(`notifications/${m.id}`, { da_xem: e.target.checked }))) }), ' Đã xem'),
      huyHieu(LOAI_TB[m.loai], 'lam'), huyHieu(...TT_TB[m.tinh_trang]), m.ngoai_gio_hanh_chinh && m.loai === 'HUY_CA' ? huyHieu('Ngoài giờ hành chính', 'vang') : null),
    h('p', m.noi_dung), m.tu_ra.length > 0 && h('div.dau-ca', h('span.phu', 'Tự rà:'), m.tu_ra.map(([dat, c]) => huyHieu(c, dat ? 'luc' : dat === false ? 'do' : 'vang'))), h('p.phu', `Nhận lúc ${lucVn(m.created_at)}`, m.da_xem_luc && `, ${m.nguoi_xem ?? ''} xem lúc ${lucVn(m.da_xem_luc)}`), m.phan_hoi && h('p', 'Lý do từ chối: ', m.phan_hoi), thu(m.thu),
    m.tinh_trang === 'CHO' && yc && h('div.hang-nut', m.chua_khop ? nut('Xác nhận cán bộ trước', () => di('tai-khoan'), 'chinh') : nut('Duyệt', () => duyetYeuCau(m), 'chinh'), nut('Từ chối', () => tuChoiYeuCau(m.inbox_id), 'nguy'), nut('Xem chi tiết', () => di(`inbox/${m.inbox_id}`))),
    m.tinh_trang === 'CHO' && m.loai === 'TAI_KHOAN' && h('div.hang-nut', nut('Xác nhận cán bộ', () => di('tai-khoan'), 'chinh')));
  };
  const nhom = (ten, moTa, ds, mo = true) => h('details.nhom', { open: mo }, h('summary', h('h2', `${ten} (${ds.length})`)), h('p.phu', moTa), ds.length ? h('ul.ds', ds.map(muc)) : trong('Không có mục nào.'));
  return [!d.co_thu && h('p.luu-y.canh', 'Chưa cấu hình hộp thư gửi. Thư báo cho cán bộ đang nằm chờ.'),
    nhom('Đang chờ', 'Chưa đánh dấu xem và chưa duyệt.', d.CHO), nhom('Đã xem, chưa quyết định', 'Đánh dấu đã xem không phải là duyệt. Ca chỉ thay đổi khi bấm Duyệt.', d.DA_XEM), nhom('Đã xong', 'Đã duyệt, từ chối hoặc không cần làm gì thêm.', d.XONG, false)];
};
async function duyetYeuCau(m) {
  if (m.loai === 'HUY_CA' && m.ngoai_gio_hanh_chinh && m.quyet_dinh_ngoai_gio !== 'CHAP_NHAN') { di(`inbox/${m.inbox_id}`); bao('Yêu cầu gửi ngoài giờ hành chính, hãy quyết định có nhận hay không trước.', 'canh'); return; }
  const kq = await coKhanCap((k) => gui('inbox/confirm', { id: m.inbox_id, ma: 'n1', da_soat: true, ...k }));
  if (kq) { bao(`${kq.ket_qua.tom_tat ?? 'Đã duyệt'}. Thư báo sẽ được gửi cho cán bộ.`); if (kq.ket_qua.vi_tri_id) di(`can-thay/${kq.ket_qua.vi_tri_id}`); else await ve(); }
}
const tuChoiYeuCau = (id) => hoiLyDo('Từ chối yêu cầu', async (d) => { await gui('inbox/confirm', { id, ma: 'n1', bo_qua: true, ly_do: d.ly_do }); bao('Đã từ chối.'); await ve(); }, { nutLuu: 'Từ chối', kieu: 'nguy', dau: h('p', 'Cán bộ sẽ thấy lý do này ở mục Yêu cầu của tôi. Hệ thống không gửi thư khi từ chối.') });

// ---------- Tin nhắn ----------

TRANG.inbox = async (id) => (id ? veTin(await lay(`inbox/${id}`)) : dsTin());
async function dsTin() {
  const ds = await lay('inbox', { can_xu_ly: 1 });
  const tatCa = h('div');
  datDem({ inbox: ds.length });
  const dong = (t) => h('li.the.bam', h('a', { href: `#/inbox/${t.id}` }, h('div.dau-ca', huyHieu(...TT_TIN[t.trang_thai_thong_tin]), huyHieu(t.nguon_tin, 'lam'), t.co_nghi_van_trung && !t.xu_ly_trung ? huyHieu('Nghi trùng', 'do') : null,
    t.ngoai_gio_hanh_chinh ? huyHieu('Ngoài giờ hành chính', 'vang') : null), h('p.tin', t.noi_dung_goc), t.ly_do_cho_xac_minh && h('p.phu', t.ly_do_cho_xac_minh), h('p.phu', lucVn(t.gui_luc ?? t.created_at))));
  return [the(h('h2', 'Dán tin nhắn mới'), formTrang([{ k: 'noi_dung', ten: 'Nội dung tin', kieu: 'dai', dong: 5, can: true, goiY: 'Dán nguyên văn từ Zalo, SMS hoặc email. Một tin có thể có nhiều nội dung.' },
    { k: 'nguon_tin', ten: 'Nguồn', chon: { Zalo: 'Zalo', SMS: 'SMS', Email: 'Email', 'Khác': 'Khác' }, gt: 'Zalo', can: true, trong: false },
    { k: 'gui_luc', ten: 'Giờ gửi tin', kieu: 'datetime-local', goiY: 'Để trống nếu trong tin đã có giờ. Dùng để kiểm tra giờ hành chính với tin hủy ca.' }], 'Phân tích tin', async (d) => { const t = await gui('inbox/parse', d); di(`inbox/${t.id}`); })),
  h('h2', `Cần xử lý (${ds.length})`), ds.length ? h('ul.ds', ds.map(dong)) : trong('Không còn tin nào chờ xử lý.'),
  tatCa, nut('Xem các tin đã xử lý', async (e) => { const n = e.currentTarget ?? e.target; const x = (await lay('inbox')).filter((t) => t.trang_thai_thong_tin === 'DA_XAC_MINH'); thay(tatCa, h('h2', `Đã xử lý (${x.length})`), x.length ? h('ul.ds', x.map(dong)) : trong('Chưa có tin nào.')); n.remove?.(); })];
}
function veTin(t) {
  const trungCho = !!t.co_nghi_van_trung && !t.xu_ly_trung;
  const huy = t.noi_dung.some((n) => n.yeu_cau === 'HUY_CA');
  const taiLai = (x) => thay($('#nd'), veTin(x));
  const quyet = (qd, chu) => hoiLyDo(chu, async (d) => { await gui(`inbox/${t.id}/office-hours-decision`, { quyet_dinh: qd, ly_do: d.ly_do }); await ve(); });
  return [h('p', h('a', { href: '#/inbox' }, '← Tất cả tin nhắn')), the(h('div.dau-ca', huyHieu(...TT_TIN[t.trang_thai_thong_tin]), huyHieu(t.nguon_tin, 'lam')), h('pre.tin-goc', t.noi_dung_goc),
    h('p.phu', t.gui_luc ? `Gửi lúc ${lucVn(t.gui_luc)}. ` : 'Chưa có giờ gửi. ', !t.nguoi_gui_id && t.trang_thai_thong_tin !== 'DA_XAC_MINH' && nut('Sửa giờ gửi', () => hopForm('Giờ gửi tin', [{ k: 'gui_luc', ten: 'Giờ gửi', kieu: 'datetime-local', can: true, gt: t.gui_luc?.slice(0, 16).replace(' ', 'T') }, { k: 'ly_do', ten: 'Lý do', can: true }], async (d) => { await sua(`inbox/${t.id}/sent-time`, d); await ve(); }), 'nho')),
    trungCho && h('div.luu-y.canh', h('p', h('strong', 'Tin này có thể trùng với tin đã nhận:')), t.tin_cu && h('pre.tin-goc', t.tin_cu.noi_dung_goc), h('div.hang-nut', [['GOP', 'Gộp vào tin cũ'], ['XOA', 'Bỏ tin này'], ['GIU_LAI', 'Giữ cả hai']].map(([c, n]) => nut(n, async () => { await gui(`inbox/${t.id}/resolve-duplicate`, { cach: c }); if (c === 'GIU_LAI') await ve(); else { bao('Đã bỏ tin trùng.'); di('inbox'); } })))),
    huy && !!t.ngoai_gio_hanh_chinh && !t.quyet_dinh_ngoai_gio && h('div.luu-y.canh', h('p', h('strong', 'Tin hủy ca gửi ngoài giờ hành chính.'), ' Bạn quyết định có nhận hay không.'), h('div.hang-nut', nut('Vẫn nhận tin này', () => quyet('CHAP_NHAN', 'Nhận tin ngoài giờ'), 'chinh'), nut('Yêu cầu gửi lại trong giờ', () => quyet('TU_CHOI', 'Yêu cầu gửi lại')))),
    t.quyet_dinh_ngoai_gio && h('p.phu', `Tin ngoài giờ: ${t.quyet_dinh_ngoai_gio === 'CHAP_NHAN' ? 'đã nhận' : 'yêu cầu gửi lại'}`)),
  t.noi_dung.map((n) => theNoiDung(t, n, taiLai, trungCho))];
}
function theNoiDung(t, n, taiLai, khoa) {
  const khungThe = the();
  const veLai = (n) => {
    const thu = async (d) => veLai(await gui(`inbox/${t.id}/check`, { ma: n.ma, du_lieu: { ...giaTri(), ...d } }));
    const giaTri = () => Object.fromEntries(['loai', 'yeu_cau', 'can_bo_id', 'ngay_thi', 'ca_thi_ma', 'loai_ky_thi', 'he', 'ky_hieu_phu', 'phong_thi', 'den_ngay', 'den_ca', 'nguoi_thay_id', 'phan_cong_id', 'phan_cong_2_id', 'tieu_de', 'noi_dung_chi_tiet', 'ngay_thuc_hien', 'gio_bat_dau', 'gio_ket_thuc', 'han_chot_hoan_thanh', 'nhom_cong_viec'].map((k) => [k, n[k] ?? null]));
    if (n.trang_thai !== 'CHO') {
      thay(khungThe, h('div.dau-ca', n.trang_thai === 'DA_XAC_NHAN' ? huyHieu('Đã lưu', 'luc') : huyHieu(t.nguoi_gui_id ? 'Đã từ chối' : 'Đã bỏ qua')), h('p', n.tom_tat ?? n.trich), n.phan_hoi && h('p.phu', n.phan_hoi));
      return;
    }
    const khoaSua = !!t.nguoi_gui_id;
    const ca = n.loai === 'CA_THI';
    const f = h('form.bieu-mau.luoi', { onsubmit: (e) => e.preventDefault(), onchange: (e) => {
      if (!e.target.name || khoaSua) return;
      const d = { [e.target.name]: e.target.value || null };
      if (['can_bo_id', 'ngay_thi', 'ca_thi_ma', 'he', 'loai_ky_thi', 'yeu_cau'].includes(e.target.name)) { d.phan_cong_id = null; d.phan_cong_2_id = null; d.ky_hieu_phu = null; }
      chay(null, () => thu(d));
    } });
    const uuTien = n.goi_y_nguoi ?? [];
    if (!khoaSua) {
      gan(f, [oNhap({ k: 'loai', ten: 'Loại nội dung', chon: { CA_THI: 'Ca thi', GHI_CHU: 'Ghi chú, công việc' }, gt: n.loai, can: true }),
        ca && [oNhap({ k: 'yeu_cau', ten: 'Yêu cầu', chon: YC, gt: n.yeu_cau, can: true }), oCanBo({ k: 'can_bo_id', ten: 'Cán bộ', gt: n.can_bo_id ?? '', uuTien }),
          oNhap({ k: 'ngay_thi', ten: 'Ngày thi', kieu: 'date', gt: n.ngay_thi, can: true }), oNhap({ k: 'ca_thi_ma', ten: 'Ca', gt: n.ca_thi_ma, can: true }), oNhap(oHe(n.he)), oNhap(oKy(n.loai_ky_thi)),
          ['DOI_CA', 'DOI_CHEO'].includes(n.yeu_cau) && [oNhap({ k: 'den_ngay', ten: 'Đổi sang ngày', kieu: 'date', gt: n.den_ngay, can: true }), oNhap({ k: 'den_ca', ten: 'Đổi sang ca', gt: n.den_ca, can: true })],
          ['THAY_THE', 'DOI_CHEO'].includes(n.yeu_cau) && oCanBo({ k: 'nguoi_thay_id', ten: n.yeu_cau === 'DOI_CHEO' ? 'Người đổi cùng' : 'Người thay', gt: n.nguoi_thay_id ?? '', uuTien: n.goi_y_nguoi_thay ?? [] })],
        n.loai === 'GHI_CHU' && truongGhiChu(n).map(oNhap)]);
    }
    const daSoat = h('input', { type: 'checkbox' });
    const chon = (ten, ds, k) => ds?.length > 0 && h('div.luu-y', h('p', h('strong', ten)), h('ul.ds-gon', ds.map((p) => h('li', nhanCa(p), ` ${tenCb(p)} · ${moTaCa(p)} `, nut('Chọn', () => thu({ [k]: p.id }), 'nho')))));
    const luu = async () => {
      const kq = await coKhanCap((k) => gui('inbox/confirm', { id: t.id, ma: n.ma, du_lieu: giaTri(), da_soat: daSoat.checked, ...k }));
      if (!kq) return;
      bao(kq.ket_qua.tom_tat ?? 'Đã lưu.');
      if (kq.ket_qua.vi_tri_id) di(`can-thay/${kq.ket_qua.vi_tri_id}`);
      else taiLai(kq.tin);
    };
    thay(khungThe, h('p.tin', `“${n.trich}”`), n.nhan_ca && h('p', nhanCa({ nhan_ca: n.nhan_ca, he: n.he })), f,
      n.loi.length > 0 && h('ul.luu-y.canh', n.loi.map((x) => h('li', x))), chon('Chọn đúng phân công cần sửa', n.ung_vien, 'phan_cong_id'), chon('Chọn ca của người đổi cùng', n.ung_vien_2, 'phan_cong_2_id'),
      n.xung_dot && h('p.luu-y.canh', n.xung_dot, ' Nếu vẫn lưu, bạn sẽ được hỏi lý do bố trí khẩn cấp.'),
      n.can_soat.length > 0 && h('div.luu-y.canh', h('ul', n.can_soat.map((x) => h('li', x))), h('label.o-tich', daSoat, ' Đã kiểm tra, nội dung đúng')),
      h('div.hang-nut', nut(khoaSua ? 'Duyệt' : 'Xác nhận và lưu', luu, 'chinh', { disabled: khoa || n.loi.length > 0 }), khoaSua ? nut('Từ chối', () => tuChoiYeuCau(t.id), 'nguy') : nut('Bỏ qua nội dung này', async () => { const r = await gui('inbox/confirm', { id: t.id, ma: n.ma, bo_qua: true }); taiLai(r.tin); }), khoa && h('span.phu', 'Hãy xử lý tin trùng trước.')));
  };
  veLai(n);
  return khungThe;
}

// ---------- Lịch thi ----------

const L = { tu: null, he: '', dot: '' };
TRANG.lich = async () => {
  const dots = await lay('exam-periods');
  if (!L.tu) {
    const nay = homNay();
    const d = dots.find((x) => x.ngay_bat_dau && x.ngay_ket_thuc >= nay);
    L.tu = d && d.ngay_bat_dau > nay ? d.ngay_bat_dau : (d ? nay : dots.find((x) => x.ngay_bat_dau)?.ngay_bat_dau ?? nay);
  }
  const den = congNgay(L.tu, 6);
  const t = await lay('timeline', { tu: L.tu, den, he: L.he, dot_thi_id: L.dot });
  const doi = (x) => { Object.assign(L, x); ve(); };
  const ngay = [...new Set([...t.ca.map((c) => c.ngay_thi), ...t.ghi_chu.map((g) => g.ngay_thuc_hien)])].sort();
  return [h('div.bo-loc', nut('← Tuần trước', () => doi({ tu: congNgay(L.tu, -7) })), h('label', 'Từ ngày ', h('input', { type: 'date', value: L.tu, onchange: (e) => e.target.value && doi({ tu: e.target.value }) })), h('span', `đến ${ngayVn(den)}`), nut('Tuần sau →', () => doi({ tu: congNgay(L.tu, 7) })), nut('Hôm nay', () => doi({ tu: homNay() })),
    h('label', 'Hệ ', h('select', { value: L.he, onchange: (e) => doi({ he: e.target.value }) }, h('option', { value: '' }, 'Cả hai hệ'), Object.entries(HE).map(([k, v]) => h('option', { value: k }, v)))),
    h('label', 'Đợt ', h('select', { value: L.dot, onchange: (e) => { const d = dots.find((x) => x.id === e.target.value); doi({ dot: e.target.value, ...(d?.ngay_bat_dau ? { tu: d.ngay_bat_dau } : {}) }); } }, h('option', { value: '' }, 'Mọi đợt'), dots.map((d) => h('option', { value: d.id }, d.ten_dot)))), nut('Thêm lớp thi', () => hopLopThi(null, dots))), chuGiai(),
  !dots.length ? trong(['Chưa có lịch thi. ', h('a', { href: '#/nhap' }, 'Nhập file Excel lịch thi')]) : !ngay.length ? trong('Không có ca thi hay ghi chú nào trong khoảng ngày này.') : ngay.map((n) => h('section.ngay', h('h2', `${thuCua(n)}, ${ngayVn(n)}`), h('ul.ds.luoi-ca', t.ca.filter((c) => c.ngay_thi === n).map(theCa)),
    t.ghi_chu.filter((g) => g.ngay_thuc_hien === n).map((g) => h('p.ghi-chu-ngay', huyHieu(g.nhom_cong_viec), ' ', g.gio_bat_dau && `${gioVn(g.gio_bat_dau)} `, g.tieu_de))))];
};
function tinhTrang(c) {
  const n = c.nguoi.filter((p) => p.vai_tro === 'CHINH' && !p.cho_thay_nguoi).length;
  return [c.gap && huyHieu('Cần thay gấp', 'do'), !c.gap && c.can_thay ? huyHieu('Cần người thay', 'vang') : null,
    c.so_nguoi_can ? (n >= c.so_nguoi_can ? huyHieu(`Đủ người (${n}/${c.so_nguoi_can})`, 'luc') : huyHieu(`Thiếu người (${n}/${c.so_nguoi_can})`, 'vang')) : huyHieu(`Đã có ${n} người`)];
}
const theCa = (c) => h('li.the.ca', h('div.dau-ca', nhan(c), tinhTrang(c)), h('p.gio-ca', `Ca ${c.ca_thi_ma} · `, h('strong', khoangGio(c)), ` · ${c.so_lop} lớp${c.so_sinh_vien ? `, ${c.so_sinh_vien} SV` : ''}`),
  h('ul.ds-nguoi', c.nguoi.map((p) => h('li', h('button.lien-ket', { type: 'button', onclick: () => chay(null, () => hopPhanCong(p.id)) }, tenCb(p)), p.phong_thi && h('span.phu', p.phong_thi), p.vai_tro === 'DU_PHONG' && huyHieu('Dự phòng', 'lam'), p.cho_thay_nguoi && huyHieu('Xin hủy', 'vang'), p.can_xem_lai ? huyHieu('Cần xem lại', 'vang') : null))), !c.so_lop && h('p.luu-y.canh', 'Ca này không còn lớp nào thi.'), vePhong(c), h('div.hang-nut', nut('Thêm người', () => hopThemNguoi(c), 'nho'), c.so_lop > 0 && nut('Phòng thi', () => hopPhong(c), 'nho')));
const vePhong = (c) => (c.phong?.length ? h('p.phu', 'Phòng: ', c.phong.map((p) => `${p.phong} ${p.so_can ? `${p.so_co}/${p.so_can}` : `${p.so_co} người, chưa khai số cần`}`).join(' · ')) : h('p.phu', 'Chưa có danh sách phòng nên cán bộ chưa đăng ký được ca này.'));
/** Khai phòng của một ca và số cán bộ mỗi phòng (1 đến 3). */
function hopPhong(c) {
  const soNguoi = (ten, gt, nhan) => h('select', { name: ten, value: gt ?? '', 'aria-label': nhan }, h('option', { value: '' }, 'Chưa khai'), [1, 2, 3].map((n) => h('option', { value: n }, `${n} người`)));
  const cu = c.phong ?? [];
  return hopForm(`Phòng thi của ${c.nhan_ca}`, [
    cu.length > 0 && bang(['Phòng', 'Số cán bộ cần', 'Bỏ'], cu.map((p, i) => h('tr', h('td', p.phong, h('p.phu', `đang có ${p.so_co}`)), h('td', soNguoi(`so_${i}`, p.so_can, `Số cán bộ cần ở phòng ${p.phong}`)), h('td', h('input', { type: 'checkbox', name: `bo_${i}`, 'aria-label': `Bỏ phòng ${p.phong}` }))))),
    { k: 'them', ten: 'Thêm phòng', kieu: 'dai', dong: 4, goiY: 'Mỗi dòng một phòng, dán từ Excel được. Muốn ghi riêng số người thì thêm dấu phẩy, ví dụ: E101, 2' },
    h('div.o', h('label', 'Số cán bộ cho các phòng vừa thêm ', soNguoi('so_them', '', 'Số cán bộ cho các phòng vừa thêm'))),
    { k: 'ly_do', ten: 'Lý do', can: cu.length > 0 }], async (d) => {
    const them = d.them.split('\n').map((s) => s.trim()).filter(Boolean).map((s) => { const m = /^(.*?)\s*[,;\t]\s*(\d+)$/.exec(s); return m ? { phong: m[1], so_can: m[2] } : { phong: s, so_can: d.so_them }; });
    await sua('exam-rooms', { ...khoaCa(c), ly_do: d.ly_do, phong: [...cu.map((p, i) => ({ phong: p.phong, so_can: d[`so_${i}`], bo: d[`bo_${i}`] })).filter((p) => !p.bo), ...them] });
    bao('Đã lưu phòng thi.');
    await ve();
  }, { dau: h('p.phu', 'Mỗi phòng từ 1 đến 3 cán bộ. Phòng đã khai số người sẽ hiện ô trống trên trang cán bộ.') });
}

async function hopCa(c0) {
  const t = await lay('timeline', { tu: c0.ngay_thi, den: c0.ngay_thi, he: c0.he });
  const c = t.ca.find((x) => x.nhan_ca === c0.nhan_ca);
  if (!c) { bao('Ca này không còn trong lịch thi.', 'canh'); return; }
  await hop(c.nhan_ca, (dong) => [h('p', `${moTaCa(c)} · ${KY[c.loai_ky_thi]}, ${HE[c.he].toLowerCase()}`), h('div.dau-ca', tinhTrang(c)), h('h3', 'Người coi thi'),
    c.nguoi.length ? h('ul.ds-gon', c.nguoi.map((p) => h('li', h('button.lien-ket', { type: 'button', onclick: () => { dong(); chay(null, () => hopPhanCong(p.id)); } }, tenCb(p)), ' ', p.phong_thi && h('span.phu', `phòng ${p.phong_thi} `), p.vai_tro === 'DU_PHONG' && huyHieu('Dự phòng', 'lam'), p.cho_thay_nguoi && huyHieu('Xin hủy', 'vang')))) : trong('Chưa có ai.'),
    vePhong(c), h('h3', `Lớp thi (${c.lop.length})`), bang(['Lớp', 'Môn', 'Giờ', 'SV', 'Giảng viên', 'Ghi chú', ''], c.lop.map((l) => h('tr', h('td', `${l.ma_mon}/${l.ma_lop}`), h('td', l.ten_mon), h('td', khoangGio(l)), h('td', l.so_sinh_vien), h('td', l.ten_cb_giang_day), h('td', l.ghi_chu), h('td', nut('Sửa', () => { dong(); return hopLopThi(l); }, 'nho'))))),
    h('div.hang-nut', nut('Thêm người', () => { dong(); return hopThemNguoi(c); }, 'chinh'), nut('Phòng thi', () => { dong(); return hopPhong(c); }))], true);
}
async function hopThemNguoi(c) {
  const g = await lay('exam-slots/suggestions', khoaCa(c));
  await napCanBo();
  let phong = null;
  const luu = async (id, vai) => {
    const kq = await coKhanCap((k) => gui('assignments', { ...khoaCa(c), can_bo_id: id, vai_tro: vai, phong_thi: phong?.value || null, ...k }));
    if (kq) { bao(`Đã phân công ${tenCb(kq)}.`); await ve(); }
    return kq;
  };
  await hop(`Thêm người vào ${c.nhan_ca}`, (dong) => {
    const vai = h('select', h('option', { value: 'CHINH' }, 'Coi thi'), h('option', { value: 'DU_PHONG' }, 'Dự phòng'));
    phong = c.phong?.length ? h('select', h('option', { value: '' }, 'Chưa xếp phòng'), c.phong.map((p) => h('option', { value: p.phong, disabled: p.so_co >= 3 }, `${p.phong} (${p.so_co}${p.so_can ? `/${p.so_can}` : ''} người)`))) : null;
    return [h('p', moTaCa(c)), h('div.o', h('label', 'Vai trò ', vai)), phong && h('div.o', h('label', 'Phòng ', phong)), h('h3', 'Gợi ý'), g.goi_y.length ? dsGoiY(g.goi_y, async (x) => { if (await luu(x.id, vai.value)) dong(); }) : trong('Không có ai phù hợp để gợi ý.'),
      h('h3', 'Hoặc chọn người khác'), formTrang([oCanBo({ k: 'can_bo_id', ten: 'Cán bộ' })], 'Phân công', async (d) => { if (await luu(d.can_bo_id, vai.value)) dong(); })];
  });
}
const dsGoiY = (ds, chon, tuChoi = null) => h('ul.ds', ds.map((x) => h('li.goi-y', h('div', h('strong', tenCb(x)), x.so_dien_thoai && h('a', { href: `tel:${x.so_dien_thoai}` }, ` ${x.so_dien_thoai}`), h('p.phu', x.ly_do), x.canh_bao?.length > 0 && h('div', x.canh_bao.map((y) => huyHieu(y, 'vang')))), h('div.hang-nut', nut('Chọn', () => chon(x), 'chinh'), tuChoi && nut('Đã từ chối', () => tuChoi(x))))));

async function hopPhanCong(id) {
  const [p, ls] = await Promise.all([lay(`assignments/${id}`), lay(`audit-logs/${id}`), CB.length ? null : napCanBo()]);
  const xong = async (chu) => { bao(chu); await ve(); };
  const huy = p.trang_thai_thong_tin === 'DA_HUY';
  await hop(tenCb(p), (dong) => [h('p', nhanCa(p), ` ${moTaCa(p)}`, p.phong_thi && ` · phòng ${p.phong_thi}`), p.ma_mon && h('p', `Lớp ${p.ma_mon}/${p.ma_lop} ${p.ten_mon}`), p.can_bo_id !== p.can_bo_ban_dau_id && h('p.phu', `Người được phân công ban đầu: ${p.ten_ban_dau} (${p.ma_ban_dau})`),
    p.can_xem_lai ? h('div.luu-y.canh', h('p', p.ly_do_xem_lai), nut('Đã xem, giữ nguyên', () => { dong(); return hoiLyDo('Giữ nguyên phân công', async (d) => { await sua(`assignments/${id}`, { da_xem_lai: true, cap_nhat_gio: true, ly_do: d.ly_do }); await xong('Đã cập nhật.'); }); })) : null,
    p.cho_thay_nguoi && h('p.luu-y.canh', 'Cán bộ đã xin hủy ca này, đang chờ người thay.'), p.ghi_chu && h('p', p.ghi_chu),
    !huy && h('div.hang-nut', p.cho_thay_nguoi ? nut('Giữ lại, không hủy nữa', () => { dong(); return hoiLyDo('Giữ lại cán bộ này', async (d) => { await sua(`assignments/${id}`, { giu_lai: true, ly_do: d.ly_do }); await xong('Đã giữ lại.'); }); })
      : nut('Xin hủy, tìm người thay', () => { dong(); return hoiLyDo('Ghi nhận xin hủy', async (d) => { await sua(`assignments/${id}/cancel`, { tim_nguoi_thay: true, ly_do: d.ly_do }); bao('Đã mở vị trí cần thay.'); di('can-thay'); }); }),
    nut('Sửa', () => { dong(); return hopSuaPhanCong(p, xong); }), nut('Hủy hẳn', () => { dong(); return hoiLyDo('Hủy phân công', async (d) => { await sua(`assignments/${id}/cancel`, d); await xong('Đã hủy phân công.'); }, { nutLuu: 'Hủy phân công', kieu: 'nguy', them: [{ k: 'do_can_bo', ten: 'Do cán bộ xin hủy (tính vào thống kê)', kieu: 'tich' }] }); }, 'nguy')),
    h('h3', 'Lịch sử thay đổi'), veLichSu(ls)], true);
}
const hopSuaPhanCong = (p, xong) => hopForm('Sửa phân công', [oCanBo({ k: 'can_bo_id', ten: 'Cán bộ', gt: p.can_bo_id }), { k: 'ngay_thi', ten: 'Ngày thi', kieu: 'date', gt: p.ngay_thi, can: true }, { k: 'ca_thi_ma', ten: 'Ca', gt: p.ca_thi_ma, can: true }, { k: 'phong_thi', ten: 'Phòng', gt: p.phong_thi }, { k: 'ghi_chu', ten: 'Ghi chú', kieu: 'dai', gt: p.ghi_chu },
  { k: 'do_can_bo', ten: 'Do cán bộ yêu cầu (tính vào thống kê)', kieu: 'tich' }, { k: 'ly_do', ten: 'Lý do', can: true }], async (d) => { const kq = await coKhanCap((k) => sua(`assignments/${p.id}`, { ...d, ...k })); if (kq) await xong('Đã lưu.'); });
const TEN_TRUONG = { can_bo_id: 'Cán bộ', ngay_thi: 'Ngày thi', ca_thi_ma: 'Ca', gio_bat_dau: 'Giờ bắt đầu', gio_ket_thuc: 'Giờ kết thúc', phong_thi: 'Phòng', ghi_chu: 'Ghi chú', yeu_cau_gan_nhat: 'Yêu cầu', trang_thai_thong_tin: 'Trạng thái', trang_thai_cong_viec: 'Công việc', can_xem_lai: 'Cần xem lại', ly_do_xem_lai: 'Lý do xem lại', tieu_de: 'Tiêu đề', han_chot_hoan_thanh: 'Hạn chót', he: 'Hệ', so_sinh_vien: 'Số SV', thoi_luong_phut: 'Số phút', trang_thai: 'Trạng thái' };
const giaTriVn = (k, v) => (v === null || v === '' ? '(trống)' : k.startsWith('ngay') ? ngayVn(v) : k.startsWith('gio_') ? gioVn(v) : HE[v] ?? YC[v] ?? VIEC[v] ?? TT_TIN[v]?.[0] ?? v);
const veLichSu = (ls) => (ls.length ? h('ol.lich-su', ls.map((x) => h('li', h('p', h('strong', { INSERT: 'Tạo mới', UPDATE: 'Sửa', SOFT_DELETE: 'Hủy' }[x.hanh_dong] ?? x.hanh_dong), ` · ${x.nguoi_sua} · ${lucVn(x.thoi_diem_sua)}`), h('p', `Lý do: ${x.ly_do_thay_doi}`), x.thay_doi.filter((t) => TEN_TRUONG[t.truong]).map((t) => h('p.phu', `${TEN_TRUONG[t.truong]}: ${giaTriVn(t.truong, t.cu)} → ${giaTriVn(t.truong, t.moi)}`)), x.tin_goc && h('p.phu', `Tin gốc (${x.nguon_tin}): ${x.tin_goc}`)))) : trong('Chưa có thay đổi nào.'));
async function hopLopThi(l, dots = null) {
  const o = (k, ten, them = {}) => ({ k, ten, gt: l?.[k], ...them });
  dots ??= l ? [] : await lay('exam-periods');
  await hopForm(l ? `Sửa lớp ${l.ma_mon}/${l.ma_lop}` : 'Thêm lớp thi', [!l && { k: 'dot_thi_id', ten: 'Đợt thi', can: true, chon: Object.fromEntries(dots.map((d) => [d.id, d.ten_dot])), gt: L.dot }, !l && o('ma_mon', 'Mã môn', { can: true }), !l && o('ma_lop', 'Mã lớp', { can: true }), o('ten_mon', 'Tên môn', { can: true }),
    o('ngay_thi', 'Ngày thi', { kieu: 'date', can: true }), o('ca_thi_ma', 'Ca', { can: true }), o('gio_bat_dau', 'Giờ bắt đầu', { kieu: 'time', goiY: 'Để trống để lấy theo khung giờ của ca.', gt: gioVn(l?.gio_bat_dau) }), o('thoi_luong_phut', 'Số phút thi', { kieu: 'number', min: 1, max: 600, can: true }), o('so_sinh_vien', 'Số sinh viên', { kieu: 'number', min: 0 }), o('phong_thi', 'Phòng'), o('ghi_chu', 'Ghi chú'), { k: 'ly_do', ten: 'Lý do', can: !!l }],
  async (d) => { const r = l ? await sua(`exam-schedules/${l.id}`, d) : await gui('exam-schedules', d); bao(r.phan_cong_can_xem_lai ? `Đã lưu. ${r.phan_cong_can_xem_lai} phân công cần xem lại.` : 'Đã lưu.'); await ve(); },
  { dau: l && nut('Hủy lịch thi lớp này', () => hoiLyDo('Hủy lịch thi', async (d) => { await sua(`exam-schedules/${l.id}/cancel`, d); bao('Đã hủy lịch thi lớp này.'); document.querySelectorAll('dialog').forEach((x) => x.close()); await ve(); }, { nutLuu: 'Hủy lịch thi', kieu: 'nguy' }), 'nguy') });
}

// ---------- Vị trí cần người thay ----------

TRANG['can-thay'] = async (id) => {
  if (id) return veViTri(await lay(`vacancies/${id}/suggestions`));
  const ds = await lay('vacancies');
  datDem({ 'can-thay': ds.length });
  return [h('p.phu', 'Các vị trí trống do cán bộ hủy hoặc đổi ca. Vị trí gần ngày thi có nhãn Gấp và nằm trên cùng.'), ds.length ? h('ul.ds', ds.map((v) => h('li.the.ca', h('div.dau-ca', nhan(v), v.gap && huyHieu('Gấp', 'do'), v.da_qua && huyHieu('Đã qua')), h('p.gio-ca', moTaCa(v), !v.da_qua && ` · còn ${v.con_ngay} ngày`),
    h('p', `${v.ten_roi} (${v.ma_roi}) ${v.ly_do === 'HUY_CA' ? 'xin hủy' : 'đã đổi sang ca khác'}`), h('div.hang-nut', nut('Tìm người thay', () => di(`can-thay/${v.id}`), 'chinh'))))) : trong('Không có vị trí nào cần người thay.')];
};
function veViTri(x) {
  const v = x.vi_tri;
  if (v.trang_thai !== 'CAN_TIM') return [h('p', h('a', { href: '#/can-thay' }, '← Tất cả vị trí')), the(h('p', nhan(v)), h('p', v.trang_thai === 'DA_CO_NGUOI' ? `Đã có người thay: ${v.ten_thay} (${v.ma_thay}).` : 'Đã đánh dấu không cần thay.'))];
  const chon = async (id) => { const kq = await coKhanCap((k) => gui(`vacancies/${v.id}/assign`, { can_bo_id: id, ...k })); if (kq) { bao(`${tenCb(kq.phan_cong)} nhận thay.`); di('can-thay'); } };
  const kq = [h('p', h('a', { href: '#/can-thay' }, '← Tất cả vị trí')), the(h('div.dau-ca', nhan(v), v.gap && huyHieu('Gấp', 'do')), h('p.gio-ca', moTaCa(v)), h('p', `${v.ten_roi} (${v.ma_roi}) ${v.ly_do === 'HUY_CA' ? 'xin hủy' : 'đã đổi sang ca khác'}. `, v.sdt_roi && h('a', { href: `tel:${v.sdt_roi}` }, v.sdt_roi))),
    h('h2', 'Gợi ý người thay'), h('p.phu', 'Không trùng ca, đủ 15 phút nghỉ. Ưu tiên người dự phòng của ca, người không có lưu ý và người đang có ít ca. Hãy liên hệ trước khi chọn.'),
    x.goi_y.length ? dsGoiY(x.goi_y, (g) => chon(g.id), async (g) => { const y = await gui(`vacancies/${v.id}/decline`, { can_bo_id: g.id }); thay($('#nd'), veViTri(y)); }) : trong('Không còn ai phù hợp trong danh mục.'), x.con_lai > 0 && h('p.phu', `Còn ${x.con_lai} người phù hợp khác.`)];
  const khac = the(h('h2', 'Chọn người khác'));
  chay(null, async () => { if (!CB.length) await napCanBo(); gan(khac, [formTrang([oCanBo({ k: 'can_bo_id', ten: 'Cán bộ' })], 'Chọn người này', (d) => chon(d.can_bo_id)), nut('Không cần người thay', () => hoiLyDo('Không cần người thay', async (d) => { await gui(`vacancies/${v.id}/close`, d); bao('Đã đóng vị trí.'); di('can-thay'); }, { dau: v.ly_do === 'HUY_CA' && h('p', 'Phân công của người xin hủy sẽ được hủy hẳn.') }))]); });
  return [...kq, khac, x.bi_loai.length > 0 && h('details', h('summary', `Người không gợi ý (${x.bi_loai.length})`), h('ul.ds-gon', x.bi_loai.map((b) => h('li', `${tenCb(b)}: ${b.ly_do} `, b.ly_do === 'Đã từ chối' && nut('Gợi ý lại', async () => thay($('#nd'), veViTri(await gui(`vacancies/${v.id}/decline`, { can_bo_id: b.id, bo_tu_choi: true }))), 'nho')))))];
}

// ---------- Ghi nhận sau ca ----------

TRANG['ghi-nhan'] = async () => {
  const ds = await lay('attendance/pending');
  datDem({ 'ghi-nhan': ds.length });
  const xemLai = h('div');
  return [h('p.phu', 'Ghi nhận ai có mặt đúng giờ, đi trễ hoặc vắng. Dữ liệu này dùng cho thống kê.'), ds.length ? h('ul.ds', ds.map((c) => h('li.the.ca', h('div.dau-ca', nhan(c), huyHieu(`Còn ${c.chua_ghi}/${c.so_nguoi} người`, 'vang')), h('p.gio-ca', moTaCa(c)),
    h('div.hang-nut', nut('Tất cả đúng giờ', async () => { await gui('attendance/all-on-time', khoaCa(c)); bao('Đã ghi nhận.'); await ve(); }, 'chinh'), nut('Ghi từng người', () => hopGhiNhan(c)))))) : trong('Không còn ca nào chờ ghi nhận.'),
  the(h('h2', 'Sửa ghi nhận của một ca'), formTrang([{ k: 'ngay', ten: 'Ngày thi', kieu: 'date', can: true }], 'Tìm ca', async (d) => { const c = await lay('exam-slots', d); thay(xemLai, c.length ? h('ul.ds-gon', c.map((x) => h('li', nhan(x), ' ', nut('Mở', () => hopGhiNhan(x), 'nho')))) : trong('Ngày này không có ca thi.')); }), xemLai)];
};
async function hopGhiNhan(c) {
  const ds = await lay('attendance', khoaCa(c));
  if (!ds.length) { bao('Ca này không có ai để ghi nhận.', 'canh'); return; }
  await hopForm(`Ghi nhận ${c.nhan_ca}`, ds.map((p, i) => h('fieldset', h('legend', tenCb(p)), h('div.luoi', oNhap({ k: `loai_${i}`, ten: 'Có mặt', chon: { DUNG_GIO: 'Đúng giờ', DI_TRE: 'Đi trễ', VANG: 'Vắng' }, gt: p.loai ?? '', trong: 'Chưa ghi', can: false }), oNhap({ k: `phut_${i}`, ten: 'Số phút trễ', kieu: 'number', min: 1, max: 300, gt: p.so_phut_tre }), oNhap({ k: `cd_${i}`, ten: 'Có lý do chính đáng (không tính vào ý kiến)', kieu: 'tich', gt: p.ly_do_chinh_dang }), oNhap({ k: `gc_${i}`, ten: 'Ghi chú', gt: p.ghi_chu })))).concat(ds.some((p) => p.su_kien_id) ? [{ k: 'ly_do', ten: 'Lý do sửa', can: true }] : []), async (d) => {
    const g = ds.map((p, i) => ({ phan_cong_id: p.phan_cong_id, loai: d[`loai_${i}`], so_phut_tre: d[`phut_${i}`], ly_do_chinh_dang: d[`cd_${i}`], ghi_chu: d[`gc_${i}`] })).filter((x) => x.loai);
    await gui('attendance', { ds: g, ly_do: d.ly_do });
    bao('Đã ghi nhận.');
    await ve();
  });
}

// ---------- Thống kê ----------

const TK = { dot: '', cb: '', q: '' };
TRANG['thong-ke'] = async (id) => {
  if (id) return veLichSuCanBo(await lay(`staff/${id}/history`), id);
  const [dots, ds] = await Promise.all([lay('exam-periods'), lay('staff-statistics', { dot_thi_id: TK.dot, canh_bao: TK.cb })]);
  const bangTk = h('div');
  const veBang = () => { const x = timDon(ds, TK.q); thay(bangTk, x.length ? bang(['Cán bộ', 'Được giao', 'Đã coi', 'Hủy', 'Đổi', 'Lúc gấp', 'Nhận thay', 'Đi trễ', 'Vắng', 'Ý kiến tham khảo'], x.map((r) => h('tr', h('td', h('a', { href: `#/thong-ke/${r.id}` }, tenCb(r))), [r.duoc_giao, r.da_coi, r.huy, r.doi, r.luc_gap, r.nhan_thay, r.di_tre, r.vang].map((n) => h('td.so', n)),
    h('td', r.y_kien.length ? r.y_kien.map((y) => h('p', huyHieu(y.ten, 'vang'), ` ${y.cau}. `, nut('Ẩn', () => anYKien(r.id, y, false), 'nho'))) : h('span.phu', r.du_du_lieu ? 'Không có' : 'Chưa đủ dữ liệu')))), 'hep') : trong('Chưa có dữ liệu thống kê.')); };
  veBang();
  return [h('p.phu', 'Ý kiến chỉ để tham khảo khi bố trí, tính theo các ngưỡng ở mục Thiết lập. Hủy, đổi hoặc trễ có lý do chính đáng thì không tính.'), h('div.bo-loc', h('label', 'Đợt ', h('select', { value: TK.dot, onchange: (e) => { TK.dot = e.target.value; ve(); } }, h('option', { value: '' }, 'Mọi đợt'), dots.map((d) => h('option', { value: d.id }, d.ten_dot)))),
    h('label', 'Ý kiến ', h('select', { value: TK.cb, onchange: (e) => { TK.cb = e.target.value; ve(); } }, h('option', { value: '' }, 'Tất cả'), h('option', { value: 'HAY_HUY' }, 'Hay hủy, đổi ca'), h('option', { value: 'HAY_TRE' }, 'Hay đi trễ'), h('option', { value: 'TUNG_VANG' }, 'Từng vắng'))),
    h('label', 'Tìm ', h('input', { value: TK.q, oninput: (e) => { TK.q = e.target.value; veBang(); } })), h('a.nut', { href: `${GOC}api/v1/export/excel?bang=thong_ke&dot_thi_id=${TK.dot}` }, 'Xuất Excel')), bangTk];
};
const anYKien = (id, y, hienLai) => hoiLyDo(hienLai ? 'Hiện lại ý kiến' : 'Ẩn ý kiến', async (d) => { await sua(`staff/${id}/opinion`, { ma: y.ma, hien_lai: hienLai, ly_do: d.ly_do }); await ve(); }, { dau: h('p', y.cau) });
const SU_KIEN = { DUOC_GIAO: 'Được giao', NHAN_THAY: 'Nhận thay', HUY: 'Hủy ca', DOI: 'Đổi ca', DUNG_GIO: 'Có mặt đúng giờ', DI_TRE: 'Đi trễ', VANG: 'Vắng' };
function veLichSuCanBo(x, id) {
  const r = x.thong_ke;
  return [h('p', h('a', { href: '#/thong-ke' }, '← Thống kê')), the(h('h2', tenCb(x.can_bo)), h('p', [x.can_bo.don_vi_khoa, x.can_bo.so_dien_thoai, x.can_bo.email].filter(Boolean).join(' · ')), r && h('p', `Được giao ${r.duoc_giao}, đã coi ${r.da_coi}, hủy ${r.huy}, đổi ${r.doi}, đi trễ ${r.di_tre}, vắng ${r.vang}`),
    r?.y_kien.map((y) => h('p', huyHieu(y.ten, 'vang'), ` ${y.cau}. `, nut('Ẩn', () => anYKien(id, y, false), 'nho'))), r?.y_kien_an.map((y) => h('p.phu', `Đã ẩn: ${y.cau}. `, nut('Hiện lại', () => anYKien(id, y, true), 'nho')))),
  h('h2', 'Lịch sử coi thi'), x.su_kien.length ? bang(['Ngày', 'Ca', 'Sự kiện', 'Đợt', ''], x.su_kien.map((s) => h('tr', h('td', ngayVn(s.ngay_thi)), h('td', s.ca_thi_ma), h('td', SU_KIEN[s.loai], s.so_phut_tre && ` ${s.so_phut_tre} phút`, s.luc_gap ? [' ', huyHieu('Lúc gấp', 'vang')] : null, s.ly_do_chinh_dang ? [' ', huyHieu('Lý do chính đáng', 'luc')] : null, s.ghi_chu && h('p.phu', s.ghi_chu)), h('td', s.ten_dot),
    h('td', ['HUY', 'DOI', 'DI_TRE', 'VANG'].includes(s.loai) && nut(s.ly_do_chinh_dang ? 'Bỏ lý do chính đáng' : 'Có lý do chính đáng', () => hoiLyDo('Đánh dấu lý do', async (d) => { await sua(`events/${s.id}`, { ly_do_chinh_dang: !s.ly_do_chinh_dang, ly_do: d.ly_do }); await ve(); }), 'nho'))))) : trong('Chưa có sự kiện nào.')];
}

// ---------- Ghi chú ----------

const truongGhiChu = (g = {}) => [{ k: 'tieu_de', ten: 'Tiêu đề', can: true, gt: g.tieu_de }, { k: 'nhom_cong_viec', ten: 'Nhóm', chon: NHOM, gt: g.nhom_cong_viec ?? 'Khác', can: true, trong: false }, { k: 'ngay_thuc_hien', ten: 'Ngày', kieu: 'date', can: true, gt: g.ngay_thuc_hien }, { k: 'gio_bat_dau', ten: 'Giờ bắt đầu', kieu: 'time', gt: gioVn(g.gio_bat_dau) }, { k: 'gio_ket_thuc', ten: 'Giờ kết thúc', kieu: 'time', gt: gioVn(g.gio_ket_thuc) },
  { k: 'han_chot_hoan_thanh', ten: 'Hạn chót', kieu: 'datetime-local', gt: g.han_chot_hoan_thanh?.slice(0, 16).replace(' ', 'T') }, { k: 'noi_dung_chi_tiet', ten: 'Nội dung', kieu: 'dai', gt: g.noi_dung_chi_tiet }];
let gcXong = false;
TRANG['ghi-chu'] = async () => {
  const ds = await lay('tasks', gcXong ? {} : { chua_xong: 1 });
  const doiTt = (g, tt) => hoiLyDo(`Chuyển sang "${VIEC[tt]}"`, async (d) => { await sua(`tasks/${g.id}/status`, { trang_thai_cong_viec: tt, ly_do: d.ly_do }); await ve(); });
  return [h('div.bo-loc', nut('Thêm ghi chú', () => hopForm('Ghi chú mới', truongGhiChu({ ngay_thuc_hien: homNay() }), async (d) => { await gui('tasks', d); bao('Đã lưu.'); await ve(); }), 'chinh'), h('label.o-tich', h('input', { type: 'checkbox', checked: gcXong, onchange: (e) => { gcXong = e.target.checked; ve(); } }), ' Cả việc đã xong')),
    ds.length ? h('ul.ds', ds.map((g) => h('li.the', h('div.dau-ca', huyHieu(g.nhom_cong_viec, 'lam'), huyHieu(VIEC[g.trang_thai_cong_viec]), g.nhan === 'QUA_HAN' && huyHieu('Quá hạn', 'do'), g.nhan === 'SAP_DEN_HAN' && huyHieu('Sắp đến hạn', 'vang')), h('h3', g.tieu_de), h('p.phu', g.han_chot_hoan_thanh ? `Hạn ${lucVn(g.han_chot_hoan_thanh)}` : `${ngayVn(g.ngay_thuc_hien)} ${gioVn(g.gio_bat_dau)}`), g.noi_dung_chi_tiet && h('p.tin', g.noi_dung_chi_tiet),
      h('div.hang-nut', h('label', 'Chuyển sang ', h('select', { onchange: (e) => { const v = e.target.value; e.target.value = ''; if (v) doiTt(g, v); } }, h('option', { value: '' }, 'Chọn trạng thái'), Object.entries(VIEC).filter(([k]) => k !== g.trang_thai_cong_viec).map(([k, t]) => h('option', { value: k }, t)))),
        nut('Sửa', () => hopForm('Sửa ghi chú', [...truongGhiChu(g), { k: 'ly_do', ten: 'Lý do', can: true }], async (d) => { await sua(`tasks/${g.id}`, d); await ve(); })), nut('Lịch sử', async () => { const ls = await lay(`audit-logs/${g.id}`); await hop('Lịch sử thay đổi', () => veLichSu(ls)); }), nut('Xóa', () => hoiLyDo('Xóa ghi chú', async (d) => { await sua(`tasks/${g.id}`, { huy: true, ly_do: d.ly_do }); await ve(); }, { nutLuu: 'Xóa', kieu: 'nguy' }), 'nguy'))))) : trong('Không có việc nào.')];
};

// ---------- Cán bộ và tài khoản ----------

let cbTim = '';
TRANG['can-bo'] = async () => {
  await napCanBo();
  const o = h('div');
  const truong = (c = {}) => [{ k: 'ma_can_bo', ten: 'Mã cán bộ', can: true, gt: c.ma_can_bo, goiY: '4 đến 10 ký tự, chữ không dấu và số.' }, { k: 'ho_ten', ten: 'Họ tên', can: true, gt: c.ho_ten }, { k: 'don_vi_khoa', ten: 'Khoa, đơn vị', gt: c.don_vi_khoa }, { k: 'so_dien_thoai', ten: 'Số điện thoại', kieu: 'tel', gt: c.so_dien_thoai },
    { k: 'email', ten: 'Email trường', kieu: 'email', gt: c.email, goiY: `Đuôi @${DUOI_EMAIL}. Có sẵn email thì cán bộ vào trang là được nhận ra ngay.` }];
  const veBang = () => { const ds = timDon(CB, cbTim); thay(o, ds.length ? bang(['Mã', 'Họ tên', 'Đơn vị', 'Điện thoại', 'Email', ''], ds.slice(0, 500).map((c) => h('tr', h('td', c.ma_can_bo), h('td', c.ho_ten, !c.trang_thai_hoat_dong && [' ', huyHieu('Ngừng hoạt động')]), h('td', c.don_vi_khoa), h('td', c.so_dien_thoai), h('td', c.email),
    h('td', nut('Sửa', () => hopForm('Sửa cán bộ', [...truong(c), { k: 'trang_thai_hoat_dong', ten: 'Đang hoạt động', kieu: 'tich', gt: c.trang_thai_hoat_dong }, { k: 'ly_do', ten: 'Lý do', can: true }], async (d) => { await sua(`staff/${c.id}`, d); bao('Đã lưu.'); await ve(); }), 'nho'), ' ', h('a', { href: `#/thong-ke/${c.id}` }, 'Lịch sử'))))) : trong(CB.length ? 'Không tìm thấy ai.' : 'Chưa có cán bộ nào. Thêm từng người, hoặc nhập danh sách đăng ký để thêm nhiều người.')); };
  veBang();
  return [h('div.bo-loc', nut('Thêm cán bộ', () => hopForm('Thêm cán bộ', truong(), async (d) => { await gui('staff', d); bao('Đã thêm.'); await ve(); }), 'chinh'), h('label', 'Tìm ', h('input', { type: 'search', value: cbTim, oninput: (e) => { cbTim = e.target.value; veBang(); } })), h('span.phu', `${CB.length} người`)), o];
};
TRANG['tai-khoan'] = async () => {
  const [ds] = await Promise.all([lay('accounts'), napCanBo()]);
  const TT = { CHO_DUYET: ['Chờ xác nhận', 'vang'], HOAT_DONG: ['Đã nhận diện', 'luc'], KHOA: ['Đã khóa', 'do'], TU_CHOI: ['Đã từ chối', ''] };
  const chuaKhai = (u) => u.trang_thai === 'CHO_DUYET' && !u.khai_ma_can_bo;
  const doi = (u, tt, chu, kieu) => nut(chu, () => hoiLyDo(`${chu}: ${u.email}`, async (d) => { await sua(`accounts/${u.id}/status`, { trang_thai: tt, ly_do: d.ly_do }); await ve(); }, { nutLuu: chu, kieu }), kieu);
  return [h('p.phu', 'Cán bộ vào bằng email và mã 4 số tại ', h('a', { href: `${GOC}can-bo` }, `${location.origin}${GOC}can-bo`), '. Hệ thống tự nhận diện khi mã cán bộ, họ tên và số điện thoại khớp danh mục. Còn vướng thì bạn xác nhận ở đây.'), ds.length ? h('ul.ds', ds.map((u) => h('li.the', h('div.dau-ca', huyHieu(...(chuaKhai(u) ? ['Mới xem lịch', ''] : TT[u.trang_thai])), h('strong', u.email)), h('p', u.can_bo_id ? `${u.ten_can_bo} (${u.ma_can_bo})${u.so_dien_thoai ? `, điện thoại ${u.so_dien_thoai}` : ''}` : chuaKhai(u) ? 'Chưa đăng ký ca nào nên chưa khai thông tin.' : `Tự khai: ${u.ho_ten}, mã ${u.khai_ma_can_bo ?? '(chưa có)'}, điện thoại ${u.khai_so_dien_thoai ?? '(chưa có)'}`), h('p.phu', `Vào lần đầu ${lucVn(u.created_at)}`, u.lan_dang_nhap_cuoi && `, đăng nhập gần nhất ${lucVn(u.lan_dang_nhap_cuoi)}`),
    h('div.hang-nut', u.trang_thai === 'CHO_DUYET' && !chuaKhai(u) && [nut('Xác nhận', () => hopForm('Xác nhận cán bộ', [oCanBo({ k: 'can_bo_id', ten: 'Đây là cán bộ', gt: u.goi_y_id ?? '' })], async (d) => { await gui(`accounts/${u.id}/approve`, d); bao('Đã xác nhận. Thư báo sẽ được gửi. Các ca đã đăng ký vẫn chờ bạn duyệt ở Thông báo.'); await ve(); }, { nutLuu: 'Xác nhận', dau: h('p', `${u.ho_ten} khai mã ${u.khai_ma_can_bo}, điện thoại ${u.khai_so_dien_thoai ?? '(chưa có)'}, email ${u.email}. Hãy kiểm tra đúng người trước khi xác nhận.`) }), 'chinh'), doi(u, 'TU_CHOI', 'Từ chối', 'nguy')], u.trang_thai === 'HOAT_DONG' && doi(u, 'KHOA', 'Khóa tài khoản', 'nguy'), u.trang_thai === 'KHOA' && u.can_bo_id && doi(u, 'HOAT_DONG', 'Mở lại', 'chinh'))))) : trong('Chưa có cán bộ nào vào trang.')];
};

// ---------- Tra cứu, nhật ký ----------

const TC = { q: '', tu: '', den: '', he: '', ca: '', trang_thai: '', da_huy: '' };
TRANG['tra-cuu'] = async () => {
  const coLoc = Object.values(TC).some(Boolean);
  const r = coLoc ? await lay('search', TC) : null;
  const loc = (k, ten, them) => ({ k, ten, gt: TC[k], ...them });
  const f = formTrang([loc('q', 'Từ khóa', { mau: 'Tên, mã cán bộ, môn, lớp hoặc nhãn ca (DT-CK-25.12)' }), loc('tu', 'Từ ngày', { kieu: 'date' }), loc('den', 'Đến ngày', { kieu: 'date' }), loc('ca', 'Ca'), loc('he', 'Hệ', { chon: HE, trong: 'Cả hai' }), loc('trang_thai', 'Trạng thái việc', { chon: VIEC, trong: 'Tất cả' }), { k: 'da_huy', ten: 'Cả phân công đã hủy', kieu: 'tich', gt: TC.da_huy }], 'Tìm', async (d) => { Object.assign(TC, d, { da_huy: d.da_huy ? '1' : '' }); await ve(); });
  f.classList.add('luoi');
  return [the(f), r && [h('div.bo-loc', h('strong', `${r.tong.toLocaleString('vi-VN')} kết quả`), r.tong > 0 && h('a.nut', { href: `${GOC}api/v1/export/excel?${new URLSearchParams(Object.entries(TC).filter(([, v]) => v))}` }, 'Xuất Excel')), r.ca.length > 0 && the(h('h2', `Ca thi khớp nhãn (${r.ca.length})`), h('ul.ds-gon', r.ca.map((c) => h('li', nhan(c), ` ${moTaCa(c)} · ${c.so_lop} lớp`)))),
    r.ds.length ? bang(['Ca hoặc loại', 'Thời gian', 'Cán bộ', 'Nội dung', 'Trạng thái'], r.ds.map((x) => (x.loai === 'PHAN_CONG' ? h('tr', h('td', nhan(x)), h('td', moTaCa(x)), h('td', h('button.lien-ket', { type: 'button', onclick: () => chay(null, () => hopPhanCong(x.id)) }, tenCb(x))), h('td', x.ma_mon ? `${x.ma_mon}/${x.ma_lop}` : '', x.phong_thi && ` phòng ${x.phong_thi}`), h('td', x.trang_thai_thong_tin === 'DA_HUY' ? 'Đã hủy' : x.cho_thay_nguoi ? 'Xin hủy' : VIEC[x.trang_thai_cong_viec]))
      : h('tr', h('td', x.nhom_cong_viec), h('td', `${ngayVn(x.ngay_thuc_hien)} ${gioVn(x.gio_bat_dau)}`), h('td', x.ho_ten), h('td', x.tieu_de), h('td', VIEC[x.trang_thai_cong_viec]))))) : trong('Không tìm thấy phân công hay ghi chú nào.'), r.tong > r.ds.length && h('p.phu', `Chỉ hiện ${r.ds.length} dòng đầu. Xuất Excel để lấy đủ.`)]];
};
const TEN_THAO_TAC = [[/^POST auth\/login/, 'Đăng nhập'], [/^POST auth\/logout/, 'Đăng xuất'], [/^POST auth\/email-code/, 'Xin mã qua email'], [/^POST auth\/verify-email/, 'Nhập mã kiểm chứng'], [/^POST auth\/set-password/, 'Đặt mật khẩu qua liên kết'], [/^PUT auth\/password/, 'Đổi mật khẩu'], [/^GET me\/exam-slots/, 'Xem lịch thi'], [/^POST me\/requests$/, 'Cán bộ gửi yêu cầu'], [/^POST me\/requests.*withdraw/, 'Cán bộ rút yêu cầu'],
  [/^POST inbox\/parse/, 'Dán tin nhắn'], [/^POST inbox\/confirm/, 'Duyệt hoặc xác nhận tin'], [/inbox/, 'Xử lý tin nhắn'], [/^PUT notifications/, 'Đánh dấu thông báo'], [/^POST accounts.*approve/, 'Xác nhận cán bộ'], [/^PUT accounts/, 'Đổi trạng thái tài khoản'], [/^POST mails/, 'Gửi lại thư'], [/^POST vacancies.*assign/, 'Chọn người thay'], [/vacancies/, 'Xử lý vị trí cần thay'], [/^POST assignments/, 'Phân công'], [/^PUT assignments.*cancel/, 'Hủy phân công'], [/assignments/, 'Sửa phân công'], [/exam-schedules/, 'Sửa lịch thi'], [/attendance/, 'Ghi nhận sau ca'], [/^POST imports.*confirm/, 'Xác nhận nhập Excel'], [/imports/, 'Nhập Excel'], [/export/, 'Xuất Excel'], [/^\w+ staff/, 'Sửa danh mục cán bộ'], [/exam-periods/, 'Sửa đợt thi'], [/exam-rooms/, 'Khai phòng thi'], [/shifts/, 'Sửa khung giờ'], [/settings/, 'Sửa thiết lập'], [/restore/, 'Phục hồi dữ liệu'], [/backup/, 'Sao lưu'], [/tasks/, 'Sửa ghi chú'], [/events/, 'Đánh dấu lý do']];
const NK = { q: '', tu: '', den: '' };
TRANG['nhat-ky'] = async () => {
  const ds = await lay('activity-log', NK);
  const dong = (x) => h('tr', h('td', lucVn(x.luc)), h('td', x.ho_ten ?? '', h('p.phu', x.ten)), h('td', TEN_THAO_TAC.find(([re]) => re.test(x.hanh_dong))?.[1] ?? x.hanh_dong), h('td', x.doi_tuong), h('td', x.ket_qua === 'OK' ? 'Thành công' : huyHieu(`Không được (${x.ket_qua})`, 'vang')), h('td.phu', x.ip, h('br'), trinhDuyet(x.trinh_duyet)));
  const b = bang(['Lúc', 'Ai', 'Thao tác', 'Ca thi', 'Kết quả', 'Địa chỉ mạng, trình duyệt'], ds.map(dong));
  let cuoi = ds.at(-1)?.id;
  const f = formTrang([{ k: 'q', ten: 'Tìm người hoặc nhãn ca', gt: NK.q }, { k: 'tu', ten: 'Từ ngày', kieu: 'date', gt: NK.tu }, { k: 'den', ten: 'Đến ngày', kieu: 'date', gt: NK.den }], 'Lọc', async (d) => { Object.assign(NK, d); await ve(); });
  f.classList.add('luoi');
  return [h('p.phu', 'Nhật ký không sửa, không xóa được. Mật khẩu và mã kiểm chứng không được ghi vào đây.'), the(f), ds.length ? b : trong('Không có dòng nào.'), ds.length === 200 && nut('Xem thêm', async (e) => { const n = e.target; const x = await lay('activity-log', { ...NK, truoc: cuoi }); gan($('tbody', b), x.map(dong)); cuoi = x.at(-1)?.id; if (x.length < 200) n.remove(); })];
};
const trinhDuyet = (s) => { const t = /Edg\//.test(s) ? 'Edge' : /OPR\//.test(s) ? 'Opera' : /Chrome\//.test(s) ? 'Chrome' : /Firefox\//.test(s) ? 'Firefox' : /Safari\//.test(s) ? 'Safari' : s.slice(0, 30); const m = /Android/.test(s) ? 'Android' : /iPhone|iPad/.test(s) ? 'iOS' : /Windows/.test(s) ? 'Windows' : /Mac OS/.test(s) ? 'macOS' : /Linux/.test(s) ? 'Linux' : ''; return `${t} ${m}`.trim(); };

// ---------- Nhập Excel ----------

TRANG.nhap = async (id) => {
  if (id) return veLanNhap(await lay(`imports/${id}`));
  const dots = await lay('exam-periods');
  const tai = (chu, duong) => { const o = h('input', { type: 'file', accept: '.xls,.xlsx', 'aria-label': chu, required: true }); return h('form.tai-tep', { onsubmit: (e) => { e.preventDefault(); chay($('button', e.target), async () => { const d = new FormData(); d.append('tep', o.files[0]); const l = await gui(duong(), d); di(`nhap/${l.id}`); }); } }, o, h('button.nut.chinh', { type: 'submit' }, 'Tải lên và xem trước')); };
  const chonDot = h('select', { id: 'chon-dot' }, dots.map((d) => h('option', { value: d.id }, `${d.ten_dot} (${HE[d.he]})`)));
  return [the(h('h2', '1. Lịch thi'), h('p', 'Mỗi kỳ thi bắt đầu từ file này. Tải lại file mới của cùng đợt thì hệ thống so sánh và giữ các chỗ bạn đã sửa. Chưa có gì thay đổi cho đến khi bạn bấm Xác nhận.'), tai('File lịch thi', () => 'imports')),
    the(h('h2', '2. Danh sách đăng ký coi thi'), dots.length ? [h('p', 'Chọn đợt thi rồi tải file danh sách đăng ký. Lần đầu bạn chỉ cho hệ thống biết cột nào là gì.'), h('div.o', h('label', { for: 'chon-dot' }, 'Đợt thi'), chonDot), tai('File danh sách đăng ký', () => `exam-periods/${chonDot.value}/registrations/imports`)] : h('p.phu', 'Cần nhập lịch thi trước.')),
    dots.length > 0 && the(h('h2', 'Các đợt thi'), h('ul.ds-gon', dots.map((d) => h('li', h('strong', d.ten_dot), ` · ${HE[d.he]}, ${KY[d.loai_ky_thi].toLowerCase()} · ${d.so_lop} lớp, ${d.so_ca} ca, ${d.so_phan_cong} phân công `, nut('Các lần nhập', async () => { const x = await lay(`exam-periods/${d.id}/imports`); await hop('Các lần nhập', () => h('ul.ds-gon', x.map((l) => h('li', `${lucVn(l.created_at)} · ${l.loai_file === 'LICH_THI' ? 'Lịch thi' : 'Đăng ký'} · ${l.trang_thai === 'DA_XAC_NHAN' ? 'đã xác nhận' : 'đang xem trước'} · ${l.nguoi_nhap} `, h('a', { href: `${GOC}api/v1/imports/${l.id}/file` }, l.ten_tep))))); }, 'nho')))))];
};
const TEN_NHOM = { MOI: 'Mới', CAP_NHAT: 'Có thay đổi', XUNG_DOT: 'File khác chỗ bạn đã sửa', GIU_SUA: 'Giữ chỗ bạn đã sửa', KHONG_DOI: 'Không đổi', BO_QUA: 'Bỏ qua', TRUNG_DONG: 'Trùng dòng trước', LOI: 'Có lỗi' };
function veLanNhap(l) {
  const lich = l.loai_file === 'LICH_THI';
  const dat = async (d) => thay($('#nd'), veLanNhap(await sua(`imports/${l.id}`, d)));
  const dau = [h('p', h('a', { href: '#/nhap' }, '← Nhập Excel')), h('h2', `${lich ? 'Lịch thi' : 'Danh sách đăng ký'}: ${l.ten_tep}`)];
  if (l.trang_thai !== 'XEM_TRUOC') return [...dau, h('p', l.trang_thai === 'DA_XAC_NHAN' ? `Đã xác nhận lúc ${lucVn(l.xac_nhan_luc)}.` : 'Lần nhập này đã được thay bằng file tải sau.')];
  const ghep = h('form.bieu-mau', { onsubmit: (e) => { e.preventDefault(); chay($('button', ghep), () => dat({ anh_xa: docForm(ghep) })); } }, bang(['Cột trong file', 'Ví dụ', 'Là thông tin'], l.cot.map((c) => h('tr', h('td', c.ten || `Cột ${c.i + 1}`), h('td.phu', c.vi_du.join(' | ')), h('td', h('select', { name: c.i, value: c.vai_tro ?? '', 'aria-label': `Thông tin của cột ${c.ten}` }, h('option', { value: '' }, 'Không dùng'), Object.entries(l.vai_tro).map(([k, t]) => h('option', { value: k }, t))))))), h('button.nut.chinh', { type: 'submit' }, 'Dùng cách ghép này'));
  const chonTep = h('div.bo-loc', l.sheets.length > 1 && h('label', 'Sheet ', h('select', { value: l.sheet, onchange: (e) => chay(null, () => dat({ sheet: e.target.value })) }, l.sheets.map((s) => h('option', { value: s.ten }, s.ten)))), h('label', 'Dòng tiêu đề ', h('input.ngan', { type: 'number', min: 1, value: l.dong_tieu_de, onchange: (e) => chay(null, () => dat({ dong_tieu_de: Number(e.target.value) })) })));
  if (!l.da_ghep) return [...dau, l.thieu_cot && h('p.luu-y.canh', l.thieu_cot), the(h('h3', 'Cho biết mỗi cột là thông tin gì'), chonTep, ghep)];
  const x = l.xem_truoc;
  const t = x.tong;
  const dot = l.dot;
  const gy = l.goi_y_dot ?? {};
  return [...dau, h('details', h('summary', 'Cách đọc file (sheet, dòng tiêu đề, ghép cột)'), chonTep, ghep),
    lich && !(dot.da_co && dot.ma_dot) && the(h('h3', dot.da_chon ? 'Đợt thi' : 'Xác nhận đợt thi trước khi nhập'), (() => { const f = formTrang([{ k: 'ten_dot', ten: 'Tên đợt thi', gt: dot.ten_dot, can: true }, { k: 'hoc_ky', ten: 'Học kỳ', gt: dot.hoc_ky ?? gy.hoc_ky, can: true, mau: 'HK1/2026-2027' }, oKy(dot.loai_ky_thi), oHe(dot.he ?? gy.he), { k: 'ky_hieu_phu', ten: 'Ký hiệu phụ của nhãn ca', gt: dot.ky_hieu_phu, goiY: 'Chỉ cần khi nhãn ca trùng với đợt khác, ví dụ B.' }], dot.da_chon ? 'Cập nhật đợt thi' : 'Xác nhận đợt thi', (d) => dat({ dot: d })); f.classList.add('luoi'); return f; })(), !dot.da_chon && gy.he && h('p.phu', 'Học kỳ và hệ được đoán từ tên file, hãy kiểm tra lại.')),
    lich && dot.da_co && dot.ma_dot && h('p', `Đợt thi đã có: ${dot.ten_dot} (${HE[dot.he]}, ${KY[dot.loai_ky_thi].toLowerCase()}). File mới được so sánh với lịch hiện tại.`),
    the(h('h3', 'Tổng kết'), h('p', lich ? `${t.so_lop} lớp, ${t.so_ca} ca, từ ${ngayVn(t.tu_ngay)} đến ${ngayVn(t.den_ngay)}${t.huy ? `, ${t.huy} lớp hủy lịch thi` : ''}.` : `${t.so_dang_ky} đăng ký của ${t.so_nguoi} người, ${t.so_moi} phân công sẽ được thêm.`), h('p.phu', Object.entries(t.nhom).map(([k, n]) => `${TEN_NHOM[k]}: ${n}`).join(' · '), t.ngoai_bang ? ` · ${t.ngoai_bang} dòng ngoài bảng được bỏ qua` : ''),
      t.trung_nhan && h('p.luu-y.canh', t.trung_nhan), t.loi_gop.length > 0 && h('div.luu-y.canh', h('strong', `${t.dong_loi} dòng lỗi`), h('ul', t.loi_gop.slice(0, 30).map((e) => h('li', `${e.thong_diep} (dòng ${e.dong.slice(0, 15).join(', ')}${e.dong.length > 15 ? '…' : ''})`)))), t.canh_bao.length > 0 && h('div.luu-y', h('strong', 'Lưu ý, không chặn nhập'), h('ul', t.canh_bao.map((c) => h('li', c)))),
      x.anh_huong?.length > 0 && h('div.luu-y.canh', h('strong', `${x.anh_huong.length} phân công sẽ cần xem lại`), h('ul', x.anh_huong.slice(0, 20).map((a) => h('li', `${a.ho_ten} (${a.ma_can_bo}), ${a.ca}: ${a.vi_sao}`)))),
      nut('Xác nhận nhập', async () => { const r = await gui(`imports/${l.id}/confirm`); bao(lich ? 'Đã nhập lịch thi.' : `Đã thêm ${r.phan_cong_moi} phân công.`); L.tu = null; L.dot = r.dot_thi_id; di('lich'); }, 'chinh', { disabled: !x.xac_nhan_duoc }), !x.xac_nhan_duoc && h('span.phu', lich && !dot.da_chon ? ' Hãy xác nhận đợt thi trước.' : ' Hãy xử lý các mục còn lại trước.')),
    x.nguoi?.length > 0 && the(h('h3', 'Đối chiếu cán bộ'), x.nguoi.some((n) => n.moi && !n.dong_y) && nut('Đồng ý thêm tất cả người mới', () => dat({ them_can_bo: Object.fromEntries(x.nguoi.filter((n) => n.moi).map((n) => [n.khoa, true])) }), 'chinh'), h('ul.ds-gon', x.nguoi.map((n) => h('li', `${n.ten || '(không tên)'} ${n.ma ? `(${n.ma})` : ''}: `, n.loi ?? (n.moi ? 'sẽ thêm vào danh mục' : `gắn với ${n.ten_dung}`), ' ', n.moi && !n.dong_y && nut('Thêm vào danh mục', () => dat({ them_can_bo: { [n.khoa]: true } }), 'nho'), n.goi_y.map((g) => nut(`Là ${tenCb(g)}`, () => dat({ gan_can_bo: { [n.khoa]: g.id } }), 'nho')), nut('Chọn người khác', async () => { await napCanBo(); await hopForm('Chọn cán bộ', [oCanBo({ k: 'id', ten: 'Cán bộ' })], (d) => dat({ gan_can_bo: { [n.khoa]: d.id } })); }, 'nho'))))),
    x.vang.length > 0 && the(h('h3', `Không còn trong file (${x.vang.length})`), h('div.hang-nut', nut('Giữ tất cả', () => dat({ vang: Object.fromEntries(x.vang.map((v) => [v.id, 'GIU'])) })), nut('Hủy tất cả', () => dat({ vang: Object.fromEntries(x.vang.map((v) => [v.id, 'HUY'])) }), 'nguy')), h('ul.ds-gon', x.vang.map((v) => h('li', lich ? `${v.ma_mon}/${v.ma_lop} ${v.ten_mon}` : tenCb(v), ` · ca ${v.ca_thi_ma} ${ngayVn(v.ngay_thi)} `, chonHai(v.chon, { GIU: 'Giữ', HUY: 'Hủy' }, (c) => dat({ vang: { [v.id]: c } })))))),
    veDongNhap(l, x, dat, lich),
    x.theo_ca && the(h('h3', 'Số người theo ca sau khi nhập'), bang(['Ca', 'Giờ', 'Lớp', 'Người'], x.theo_ca.map((c) => h('tr', h('td', `Ca ${c.ca_thi_ma} ${ngayVn(c.ngay_thi)}`), h('td', gioVn(c.gio_bat_dau)), h('td.so', c.so_lop), h('td.so', c.so_nguoi)))))];
}
const chonHai = (gt, lua, dat) => h('span.hang-nut.gon', Object.entries(lua).map(([k, t]) => nut(t, () => dat(k), gt === k ? 'nho chon' : 'nho', { 'aria-pressed': String(gt === k) })));
function veDongNhap(l, x, dat, lich) {
  let loc = x.dong.some((d) => d.loi.length || d.xung_dot || d.nhom === 'XUNG_DOT') ? 'can' : 'tat';
  const o = the();
  const can = (d) => d.nhom !== 'BO_QUA' && (d.loi.length || d.xung_dot || d.nhom === 'XUNG_DOT' || d.nhom === 'GIU_SUA');
  const suaDong = (d) => { const g = d.gia_tri; return hopForm(`Sửa dòng ${d.so_dong}`, [lich && { k: 'ma_mon', ten: 'Mã môn', gt: g.ma_mon }, lich && { k: 'ma_lop', ten: 'Mã lớp', gt: g.ma_lop }, lich && { k: 'ten_mon', ten: 'Tên môn', gt: g.ten_mon }, { k: 'ngay_thi', ten: 'Ngày thi', kieu: 'date', gt: g.ngay_thi }, { k: 'ca_thi_ma', ten: 'Ca', gt: g.ca_thi_ma }, lich && { k: 'gio_bat_dau', ten: 'Giờ thi', kieu: 'time', gt: gioVn(g.gio_bat_dau) }, lich && { k: 'thoi_luong_phut', ten: 'Số phút', kieu: 'number', gt: g.thoi_luong_phut }], (v) => dat({ sua: { [d.id]: Object.fromEntries(Object.entries(v).filter(([k, y]) => y !== '' && y !== String(k === 'gio_bat_dau' ? gioVn(g[k]) : g[k] ?? ''))) } })); };
  const veBang = () => {
    const ds = x.dong.filter((d) => loc === 'tat' || can(d));
    thay(o, h('h3', 'Từng dòng'), h('div.bo-loc', h('label', 'Hiện ', h('select', { value: loc, onchange: (e) => { loc = e.target.value; veBang(); } }, h('option', { value: 'can' }, 'Các dòng cần xem'), h('option', { value: 'tat' }, 'Tất cả dòng'))), h('span.phu', `${ds.length} dòng`)),
      ds.length ? bang(['Dòng', lich ? 'Lớp' : 'Cán bộ', 'Ngày', 'Ca', 'Giờ', 'Tình trạng', ''], ds.slice(0, 600).map((d) => h('tr', { lop: d.loi.length ? 'loi' : '' }, h('td', d.so_dong), h('td', lich ? [`${d.gia_tri.ma_mon ?? '?'}/${d.gia_tri.ma_lop ?? '?'}`, h('p.phu', d.gia_tri.ten_mon)] : d.nguoi), h('td', ngayVn(d.gia_tri.ngay_thi)), h('td', d.gia_tri.ca_thi_ma), h('td', gioVn(d.gia_tri.gio_bat_dau), lich && d.gia_tri.thoi_luong_phut && ` · ${d.gia_tri.thoi_luong_phut}'`),
        h('td', huyHieu(TEN_NHOM[d.nhom], d.loi.length ? 'do' : d.nhom === 'XUNG_DOT' ? 'vang' : ''), d.gia_tri.huy && [' ', huyHieu('Hủy lịch thi')], d.loi.map((e) => h('p.do', e)), d.canh_bao.map((e) => h('p.phu', e)), d.khac?.map((k) => h('p.phu', `${k.ten}: ${k.hien_tai} → ${k.moi}`)), d.hien_tai && h('p.phu', d.hien_tai), d.xung_dot && h('p.do', d.xung_dot, d.khan_cap && ` (bố trí khẩn cấp: ${d.khan_cap})`)),
        h('td', (d.nhom === 'XUNG_DOT' || d.nhom === 'GIU_SUA' && !lich) && chonHai(d.chon, { GIU: 'Giữ hiện tại', FILE: 'Dùng file' }, (c) => dat({ chon: { [lich ? d.lich_id : d.phan_cong_id]: c } })), d.xung_dot && !d.khan_cap && nut('Bố trí khẩn cấp', () => hoiLyDo('Bố trí khẩn cấp', (v) => dat({ khan_cap: { [d.id]: v.ly_do } }), { dau: h('p', d.xung_dot) }), 'nho'), d.nhom !== 'BO_QUA' && nut('Sửa', () => suaDong(d), 'nho'), nut(d.bo_qua ? 'Lấy lại' : 'Bỏ dòng', () => dat({ bo_qua: { [d.id]: !d.bo_qua } }), 'nho'))))) : trong('Không có dòng nào cần xem.'), ds.length > 600 && h('p.phu', 'Chỉ hiện 600 dòng đầu.'));
  };
  veBang();
  return o;
}

// ---------- Thiết lập ----------

TRANG['thiet-lap'] = async () => {
  const [khungGio, dots, hc, ng, sl] = await Promise.all([lay('shifts'), lay('exam-periods'), lay('settings/office-hours'), lay('settings/warning-thresholds'), lay('system/backups')]);
  const oKhung = (k = {}) => [oKy(k.loai_ky_thi), oHe(k.he, { trong: 'Dùng chung cho cả hai hệ', can: false }), { k: 'ma_ca', ten: 'Mã ca', gt: k.ma_ca, can: true }, { k: 'gio_bat_dau', ten: 'Giờ bắt đầu', kieu: 'time', gt: gioVn(k.gio_bat_dau), can: true }, { k: 'hieu_luc_tu', ten: 'Áp dụng từ ngày', kieu: 'date', gt: k.hieu_luc_tu ?? homNay(), can: true }, { k: 'hieu_luc_den', ten: 'Đến ngày', kieu: 'date', gt: k.hieu_luc_den }, k.id && { k: 'ly_do', ten: 'Lý do', can: true }];
  const oDot = (d) => [{ k: 'ten_dot', ten: 'Tên đợt thi', gt: d.ten_dot, can: true }, { k: 'hoc_ky', ten: 'Học kỳ', gt: d.hoc_ky, can: true }, oKy(d.loai_ky_thi), oHe(d.he), { k: 'so_nguoi_moi_ca', ten: 'Số người cần cho mỗi ca', kieu: 'number', min: 1, max: 99, gt: d.so_nguoi_moi_ca, goiY: 'Chỉ dùng để báo thiếu người khi ca chưa khai đủ phòng. Khai phòng ở mục Lịch thi.' }, { k: 'so_ngay_gap', ten: 'Số ngày trước ngày thi được coi là gấp', kieu: 'number', min: 0, max: 30, gt: d.so_ngay_gap, can: true }, { k: 'ky_hieu_phu', ten: 'Ký hiệu phụ của nhãn ca', gt: d.ky_hieu_phu }, { k: 'ly_do', ten: 'Lý do', can: true }];
  const NG = { TY_LE_HUY: 'Hay hủy, đổi ca: tỷ lệ từ (%)', SO_LAN_HUY: 'Hay hủy, đổi ca: số lần từ', TY_LE_TRE: 'Hay đi trễ: tỷ lệ từ (%)', SO_LAN_TRE: 'Hay đi trễ: số lần từ', SO_LAN_VANG: 'Từng vắng: số lần từ', SO_CA_TOI_THIEU: 'Số ca tối thiểu để nêu ý kiến' };
  const theo = (he) => khungGio.filter((k) => k.he === he);
  const bangKhung = (ds) => (ds.length ? bang(['Kỳ thi', 'Ca', 'Bắt đầu', 'Áp dụng', ''], ds.map((k) => h('tr', h('td', KY[k.loai_ky_thi]), h('td', k.ma_ca), h('td', gioVn(k.gio_bat_dau)), h('td', `từ ${ngayVn(k.hieu_luc_tu)}${k.hieu_luc_den ? ` đến ${ngayVn(k.hieu_luc_den)}` : ''}`), h('td', nut('Sửa', () => hopForm('Sửa khung giờ', oKhung(k), async (d) => { await sua(`shifts/${k.id}`, d); await ve(); }), 'nho'))))) : trong('Chưa khai.'));
  return [the(h('h2', 'Giờ hành chính'), h('p', 'Tin hủy ca gửi ngoài khung này được gắn nhãn, bạn quyết định có nhận hay không. Chưa khai thì không kiểm tra.'), hc.khung.length ? h('ul.ds-gon', hc.khung.map((k) => h('li', `${THU[k.thu_trong_tuan % 7]}: ${gioVn(k.gio_bat_dau)}–${gioVn(k.gio_ket_thuc)}`))) : trong('Chưa khai.'), hc.ngay_nghi.length > 0 && h('p', 'Ngày nghỉ: ', hc.ngay_nghi.map((n) => `${ngayVn(n.ngay)}${n.ten ? ` (${n.ten})` : ''}`).join(', ')), nut('Sửa giờ hành chính', () => hopGioHanhChinh(hc), 'chinh')),
    the(h('h2', 'Khung giờ các ca'), h('p.phu', 'Dùng khi file lịch thi không ghi giờ. File có giờ thì lấy giờ trong file. Giờ kết thúc tính theo số phút thi của từng lớp.'), h('h3', HE.CT_KHAC), bangKhung(theo('CT_KHAC')), h('h3', HE.CHINH_QUY), bangKhung(theo('CHINH_QUY')), theo(null).length > 0 && [h('h3', 'Dùng chung'), bangKhung(theo(null))], nut('Thêm khung giờ', () => hopForm('Thêm khung giờ', oKhung(), async (d) => { await gui('shifts', d); await ve(); }), 'chinh')),
    the(h('h2', 'Đợt thi'), dots.length ? bang(['Đợt', 'Học kỳ', 'Hệ, kỳ thi', 'Ngày', 'Người mỗi ca', ''], dots.map((d) => h('tr', h('td', d.ten_dot), h('td', d.hoc_ky), h('td', `${HE[d.he]}, ${KY[d.loai_ky_thi].toLowerCase()}`), h('td', `${ngayVn(d.ngay_bat_dau)}–${ngayVn(d.ngay_ket_thuc)}`), h('td', d.so_nguoi_moi_ca ?? 'Chưa khai'), h('td', nut('Sửa', () => hopForm('Sửa đợt thi', oDot(d), async (x) => { await sua(`exam-periods/${d.id}`, { ma_dot: d.ma_dot, ngay_bat_dau: d.ngay_bat_dau, ngay_ket_thuc: d.ngay_ket_thuc, ...x }); await ve(); }), 'nho'))))) : trong('Đợt thi được tạo khi nhập file lịch thi.')),
    the(h('h2', 'Ngưỡng nêu ý kiến về cán bộ'), h('ul.ds-gon', Object.entries(NG).map(([k, t]) => h('li', `${t}: ${ng[k]}`))), nut('Sửa ngưỡng', () => hopForm('Sửa ngưỡng', [...Object.entries(NG).map(([k, t]) => ({ k, ten: t, kieu: 'number', min: 1, gt: ng[k], can: true })), { k: 'ly_do', ten: 'Lý do', can: true }], async (d) => { await sua('settings/warning-thresholds', d); await ve(); }))),
    the(h('h2', 'Sao lưu và phục hồi'), h('p.phu', 'Tự sao lưu mỗi đêm, giữ 30 ngày. File tải về dùng được khi chuyển sang máy chủ khác.'), sl.dung_luong_thap && h('p.luu-y.canh', 'Dung lượng máy chủ sắp hết.'), nut('Sao lưu ngay', async () => { await gui('system/backup'); bao('Đã sao lưu.'); await ve(); }, 'chinh'), h('ul.ds-gon', sl.ds.slice(0, 40).map((b) => h('li', `${lucVn(b.luc)} · ${{ THU_CONG: 'tự bấm', TU_DONG: 'tự động', TRUOC_PHUC_HOI: 'trước khi phục hồi' }[b.loai] ?? b.loai} `, b.con_file && [h('a', { href: `${GOC}api/v1/system/backups/${b.id}/file` }, 'Tải về'), ' ', nut('Phục hồi', () => hopForm('Phục hồi dữ liệu', [{ k: 'ly_do', ten: 'Lý do', can: true }, { k: 'mat_khau', ten: 'Mật khẩu của bạn', kieu: 'password', can: true, auto: 'current-password' }], async (d) => { await gui(`system/backups/${b.id}/restore`, d); location.reload(); }, { nutLuu: 'Phục hồi', kieu: 'nguy', dau: h('p.luu-y.canh', `Mọi dữ liệu quay về lúc ${lucVn(b.luc)}. Hệ thống sao lưu hiện trạng trước khi phục hồi và bạn sẽ phải đăng nhập lại.`) }), 'nho')]))))];
};
function hopGioHanhChinh(hc) {
  const theo = (t) => hc.khung.filter((k) => k.thu_trong_tuan === t);
  const o = (t, b) => { const k = theo(t)[b]; return [h('input', { type: 'time', name: `${t}_${b}_a`, value: gioVn(k?.gio_bat_dau), 'aria-label': `${THU[t % 7]} ${b ? 'chiều' : 'sáng'}, từ` }), ' – ', h('input', { type: 'time', name: `${t}_${b}_b`, value: gioVn(k?.gio_ket_thuc), 'aria-label': `${THU[t % 7]} ${b ? 'chiều' : 'sáng'}, đến` })]; };
  return hopForm('Giờ hành chính', [h('div', h('p.phu', 'Để trống các ô của ngày không làm việc.'), bang(['Ngày', 'Buổi sáng', 'Buổi chiều'], [1, 2, 3, 4, 5, 6, 7].map((t) => h('tr', h('td', THU[t % 7]), h('td', o(t, 0)), h('td', o(t, 1)))), 'hep')), { k: 'nghi', ten: 'Ngày nghỉ', kieu: 'dai', gt: hc.ngay_nghi.map((n) => `${ngayVn(n.ngay)} ${n.ten ?? ''}`.trim()).join('\n'), goiY: 'Mỗi dòng một ngày, ví dụ 01/01/2027 Tết Dương lịch.' }, { k: 'ly_do', ten: 'Lý do', can: true }], async (d) => {
    const khung = [];
    for (let t = 1; t <= 7; t++) for (const b of [0, 1]) { const [x, y] = [d[`${t}_${b}_a`], d[`${t}_${b}_b`]]; if (x || y) khung.push({ thu_trong_tuan: t, gio_bat_dau: x, gio_ket_thuc: y }); }
    const nghi = d.nghi.split('\n').map((s) => s.trim()).filter(Boolean).map((s) => { const m = /^(\d{1,2}\/\d{1,2}\/\d{4})\s*(.*)$/.exec(s); if (!m) throw new LoiApi({ loi: `Ngày nghỉ "${s}" cần có dạng ngày/tháng/năm.` }); return { ngay: m[1].split('/').reverse().map((x) => x.padStart(2, '0')).join('-'), ten: m[2] }; });
    await sua('settings/office-hours', { khung, ngay_nghi: nghi, ly_do: d.ly_do });
    bao('Đã lưu.');
    await ve();
  }, { rong: true });
}

// ---------- Hướng dẫn ----------

TRANG['huong-dan'] = async () => {
  const goc = `${GOC}api/v1/guide/`;
  const r = await fetch(`${goc}huong-dan.html`);
  if (!r.ok) return trong('Hướng dẫn đang được soạn.');
  const bai = $('.hd', new DOMParser().parseFromString(await r.text(), 'text/html'));
  bai.querySelectorAll('img').forEach((a) => a.setAttribute('src', goc + a.getAttribute('src')));
  bai.querySelectorAll('.hd-in').forEach((n) => { n.removeAttribute('onclick'); n.addEventListener('click', () => print()); });
  // Dấu # của trang dùng cho menu, nên liên kết trong bài chỉ cuộn đến mục.
  bai.querySelectorAll('a[href^="#hd"]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); $(a.getAttribute('href'), bai)?.scrollIntoView(); }));
  return [h('link', { rel: 'stylesheet', href: `${goc}huong-dan.css` }), bai];
};

// ---------- Khởi động ----------

async function batDau() {
  TOI = await lay('auth/me');
  if (TOI.vai_tro !== 'QUAN_LY') { location.href = `${GOC}can-bo`; return; }
  await napCanBo();
  app.replaceChildren();
  await ve();
}
(async () => {
  if (location.hash.startsWith('#/dat-mat-khau/')) { ve(); return; }
  try { await batDau(); } catch (e) { if (e.http !== 401) thay(app, khungNgoai('Quản lý ca thi', h('p.luu-y.canh', e.message ?? 'Không tải được trang.'), nut('Thử lại', () => location.reload()))); }
  if ('serviceWorker' in navigator) navigator.serviceWorker.register(`${GOC}sw.js`).catch(() => {});
})();
