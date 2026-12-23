// Phần dùng chung cho trang quản lý và trang cán bộ. Không dùng thư viện ngoài.
'use strict';

const { goc: GOC, thu: DIA_CHI_GUI, duoi: DUOI_EMAIL, donVi: DON_VI } = document.body.dataset;
const HE = { CHINH_QUY: 'Chính quy đại trà', CT_KHAC: 'Chương trình khác' };
const KY = { GIUA_KY: 'Giữa kỳ', CUOI_KY: 'Cuối kỳ' };
const THU = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
const $ = (s, g = document) => g.querySelector(s);

/** Tạo phần tử. Chữ luôn được chèn dạng văn bản nên không chạy được mã lạ trong dữ liệu. */
function h(ten, thuoc = {}, ...con) {
  const [the, ...lop] = ten.split('.');
  const e = document.createElement(the || 'div');
  if (lop.length) e.className = lop.join(' ');
  if (thuoc === null || typeof thuoc !== 'object' || thuoc instanceof Node || Array.isArray(thuoc)) {
    con.unshift(thuoc);
    thuoc = {};
  }
  for (const [k, v] of Object.entries(thuoc)) {
    if (v === undefined || v === null || v === false) continue;
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (k === 'lop') e.className += ' ' + v;
    else if (k === 'value') e.value = v;
    else if (k === 'checked' || k === 'disabled' || k === 'selected') e[k] = !!v;
    else e.setAttribute(k, v === true ? '' : v);
  }
  gan(e, con);
  if (the === 'select' && thuoc.value !== undefined) e.value = thuoc.value ?? '';
  return e;
}
function gan(e, con) {
  for (const c of con.flat(9)) if (c !== null && c !== undefined && c !== false) e.append(c instanceof Node ? c : String(c));
  return e;
}
const thay = (e, ...con) => { e.replaceChildren(); return gan(e, con); };

// ---------- Gọi máy chủ ----------

class LoiApi extends Error {
  constructor(d, http) { super(d.loi || 'Có lỗi xảy ra.'); Object.assign(this, d, { http }); }
}
let khiHetPhien = () => {};
async function goi(pt, duong, d) {
  const o = { method: pt, headers: {}, credentials: 'same-origin' };
  if (pt !== 'GET') o.headers['X-NhanKT'] = '1';
  if (d instanceof FormData) o.body = d;
  else if (pt !== 'GET') {
    o.headers['Content-Type'] = 'application/json';
    o.body = JSON.stringify(d ?? {});
  }
  let r;
  try {
    r = await fetch(`${GOC}api/v1/${duong}`, o);
  } catch {
    throw new LoiApi({ ma: 'MANG', loi: 'Không kết nối được. Hãy kiểm tra mạng rồi thử lại.' }, 0);
  }
  const x = await r.json().catch(() => ({ loi: 'Máy chủ trả lời không đúng. Hãy thử lại.' }));
  if (!r.ok) {
    if (r.status === 401 && x.ma === 'CHUA_DANG_NHAP') khiHetPhien();
    throw new LoiApi(x, r.status);
  }
  return x;
}
const lay = (d, q) => goi('GET', q ? `${d}?${new URLSearchParams(Object.entries(q).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false))}` : d);
const gui = (d, x) => goi('POST', d, x);
const sua = (d, x) => goi('PUT', d, x);

// ---------- Thông báo và hộp thoại ----------

let henBao;
function bao(chu, loai = 'tot') {
  const e = $('#bao');
  thay(e, h('p.tin-bao', { lop: loai }, chu));
  if (e.showPopover) { e.popover = 'manual'; if (e.matches(':popover-open')) e.hidePopover(); e.showPopover(); } // nằm trên cả hộp thoại
  clearTimeout(henBao);
  henBao = setTimeout(() => { e.replaceChildren(); e.hidePopover?.(); }, loai === 'loi' ? 8000 : 4000);
}
/** Chạy một thao tác khi bấm nút: khóa nút, báo lỗi nếu có. */
async function chay(nut, viec) {
  if (nut?.disabled) return;
  if (nut) { nut.disabled = true; nut.setAttribute('aria-busy', 'true'); }
  try {
    return await viec();
  } catch (e) {
    if (e instanceof LoiApi) bao(e.message, 'loi');
    else { console.error(e); bao('Trang gặp lỗi. Hãy tải lại trang.', 'loi'); }
  } finally {
    if (nut) { nut.disabled = false; nut.removeAttribute('aria-busy'); }
  }
}
const nut = (chu, viec, kieu = '', them = {}) => h('button.nut', { type: 'button', lop: kieu, onclick: (e) => chay(e.currentTarget, () => viec(e)), ...them }, chu);

/** Hộp thoại. noiDung(dong) trả về phần thân; dong(giaTri) đóng hộp. */
function hop(tieuDe, noiDung, rong = false) {
  return new Promise((xong) => {
    let kq;
    const d = h('dialog.hop', { lop: rong ? 'rong' : '', 'aria-label': tieuDe });
    const dong = (v) => { kq = v; d.close(); };
    d.addEventListener('close', () => { d.remove(); xong(kq); });
    gan(d, [h('header', h('h2', tieuDe), h('button.dong', { type: 'button', 'aria-label': 'Đóng', onclick: () => dong() }, '×')), h('div.than', noiDung(dong))]);
    $('#lop').append(d);
    d.showModal();
  });
}
/**
 * Biểu mẫu trong hộp thoại. truong: [{k, ten, kieu, gt, chon, can, goiY}]. gui(giaTri) lưu; lỗi hiện ngay trong hộp.
 */
function hopForm(tieuDe, truong, luu, { nutLuu = 'Lưu', dau = null, kieu = 'chinh', rong = false } = {}) {
  return hop(tieuDe, (dong) => {
    const loi = h('p.loi-form', { role: 'alert' });
    const f = h('form.bieu-mau', { onsubmit: async (e) => {
      e.preventDefault();
      const n = $('button[type=submit]', f);
      thay(loi);
      n.disabled = true;
      try {
        dong(await luu(docForm(f), f) ?? true);
      } catch (x) {
        if (!(x instanceof LoiApi)) console.error(x);
        thay(loi, x instanceof LoiApi ? x.message : 'Trang gặp lỗi. Hãy tải lại trang.');
        n.disabled = false;
      }
    } }, dau, truong.filter(Boolean).map(oNhap), loi, h('div.hang-nut', h('button.nut', { type: 'submit', lop: kieu }, nutLuu), h('button.nut', { type: 'button', onclick: () => dong() }, 'Đóng')));
    return f;
  }, rong);
}
function oNhap(t) {
  if (t instanceof Node) return t;
  if (t.kieu === 'tich') return h('label.o-tich', h('input', { type: 'checkbox', name: t.k, checked: t.gt }), ' ', t.ten);
  const chung = { name: t.k, required: t.can, value: t.gt ?? '', id: `o-${t.k}` };
  const o = t.chon ? h('select', chung, (t.trong !== false) && h('option', { value: '' }, t.trong ?? 'Chọn'), Object.entries(t.chon).map(([v, c]) => h('option', { value: v }, c)))
    : t.kieu === 'dai' ? h('textarea', { ...chung, rows: t.dong ?? 3 })
      : h('input', { ...chung, type: t.kieu ?? 'text', autocomplete: t.auto ?? 'off', placeholder: t.mau, min: t.min, max: t.max, minlength: t.minlength, inputmode: t.inputmode, pattern: t.pattern });
  return h('div.o', h('label', { for: chung.id }, t.ten, t.can ? '' : h('span.phu', ' (không bắt buộc)')), o, t.goiY && h('p.phu', t.goiY));
}
const docForm = (f) => {
  const d = {};
  for (const e of f.elements) if (e.name) d[e.name] = e.type === 'checkbox' ? e.checked : e.value.trim();
  return d;
};
const hoiLyDo = (tieuDe, luu, { nutLuu = 'Xác nhận', dau = null, kieu = 'chinh', them = [] } = {}) =>
  hopForm(tieuDe, [...them, { k: 'ly_do', ten: 'Lý do', kieu: 'dai', can: true }], luu, { nutLuu, dau, kieu });

// ---------- Ngày giờ ----------

const ngayVn = (s) => (s ? s.slice(0, 10).split('-').reverse().join('/') : '');
const gioVn = (s) => (s ? s.slice(0, 5) : '');
const lucVn = (s) => (s ? `${s.slice(11, 16)} ${ngayVn(s)}` : '');
const thuCua = (s) => THU[new Date(`${s}T00:00:00`).getDay()];
const khoangGio = (c) => `${gioVn(c.gio_bat_dau)}–${gioVn(c.gio_ket_thuc)}`;
const chuoiNgay = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const homNay = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Asia/Ho_Chi_Minh' });
const congNgay = (s, n) => { const d = new Date(`${s}T00:00:00`); d.setDate(d.getDate() + n); return chuoiNgay(d); };

// ---------- Nhãn ca (BR-28) ----------

/** Nhãn ca có màu theo hệ, kèm nút sao chép. */
function nhanCa(c, mo = null) {
  const the = h(mo ? 'button.nhan-ca' : 'span.nhan-ca', { lop: c.he === 'CHINH_QUY' ? 'dt' : 'ct', type: mo ? 'button' : null, onclick: mo }, c.nhan_ca);
  return h('span.cum-nhan', the, h('button.chep', { type: 'button', title: 'Sao chép nhãn', 'aria-label': `Sao chép nhãn ${c.nhan_ca}`, onclick: async (e) => {
    e.stopPropagation();
    try { await navigator.clipboard.writeText(c.nhan_ca); bao(`Đã sao chép ${c.nhan_ca}`); } catch { bao('Trình duyệt không cho sao chép.', 'loi'); }
  } }, '⧉'));
}
const chuGiai = () => h('p.chu-giai', h('span.nhan-ca.dt', 'DT'), ' đại trà, ', h('span.nhan-ca.ct', 'CT'), ' chương trình khác, GK: giữa kỳ, CK: cuối kỳ, C2: ca 2');
const huyHieu = (chu, kieu = '') => h('span.huy-hieu', { lop: kieu }, chu);
const trong = (chu) => h('p.trong', chu);
const the = (...con) => h('section.the', ...con);

// ---------- Khung trang ----------

function logoTruong(lop = '') {
  return h('img.logo-truong', { lop, src: `${GOC}assets/icons/logo-hcmus.png`, alt: 'Logo Trường Đại học Khoa học Tự nhiên, ĐHQG-HCM', width: 900, height: 737 });
}
const chanTrang = () => h('footer.chan', h('img', { src: `${GOC}assets/icons/logo-sen.svg`, alt: 'Logo hoa sen đọng sương', width: 44, height: 44 }),
  h('p', h('strong', 'Người xây dựng web: ThS. Đinh Quốc Tuấn'), h('br'), 'Vì cộng đồng, phi lợi nhuận'));
const dauDonVi = () => (DON_VI ? h('p.don-vi', DON_VI) : null);
/** Khung cho các trang chưa đăng nhập. */
const khungNgoai = (tieuDe, ...con) => [h('main.ngoai', h('div.the.hop-ngoai', logoTruong('to'), dauDonVi(), h('h1', tieuDe), ...con)), chanTrang()];
/** Form dạng trang (không phải hộp thoại). */
function formTrang(truong, chuNut, luu, duoi = []) {
  const loi = h('p.loi-form', { role: 'alert' });
  const f = h('form.bieu-mau', { onsubmit: async (e) => {
    e.preventDefault();
    const n = $('button[type=submit]', f);
    thay(loi);
    n.disabled = true;
    try { await luu(docForm(f)); } catch (x) {
      if (!(x instanceof LoiApi)) console.error(x);
      thay(loi, x instanceof LoiApi ? x.message : 'Trang gặp lỗi. Hãy tải lại trang.');
    } finally { n.disabled = false; }
  } }, truong.map(oNhap), loi, h('button.nut.chinh', { type: 'submit' }, chuNut), duoi);
  return f;
}
const formDatMatKhau = (chuNut, luu, truoc = []) => formTrang([...truoc, { k: 'mk1', ten: 'Mật khẩu mới', kieu: 'password', can: true, auto: 'new-password', minlength: 10, goiY: 'Ít nhất 10 ký tự. Hãy đặt mật khẩu riêng cho trang này, không dùng lại mật khẩu email trường.' },
  { k: 'mk2', ten: 'Nhập lại mật khẩu', kieu: 'password', can: true, auto: 'new-password' }], chuNut, async (d) => {
  if (d.mk1 !== d.mk2) throw new LoiApi({ loi: 'Hai lần nhập mật khẩu không giống nhau.' });
  await luu(d);
});
async function dangXuat() {
  await gui('auth/logout');
  location.reload();
}
const hopDoiMatKhau = () => hopForm('Đổi mật khẩu', [{ k: 'mat_khau_cu', ten: 'Mật khẩu hiện tại', kieu: 'password', can: true, auto: 'current-password' },
  { k: 'mat_khau_moi', ten: 'Mật khẩu mới', kieu: 'password', can: true, auto: 'new-password', minlength: 10, goiY: 'Ít nhất 10 ký tự, không dùng lại mật khẩu email trường.' }], async (d) => { await sua('auth/password', d); bao('Đã đổi mật khẩu.'); });
