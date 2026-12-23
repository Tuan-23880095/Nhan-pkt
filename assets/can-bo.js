// Trang của cán bộ coi thi: vào bằng mã gửi qua email, xem lịch theo tuần, bấm ô trống để đăng ký, xin hủy ca.
'use strict';

const NGUOI_GUI = () => DIA_CHI_GUI || '(chưa cấu hình)';
const TT_YC = { CHO: ['Đang chờ duyệt', 'vang'], CHAP_NHAN: ['Đã chấp nhận', 'luc'], KHONG_NHAN: ['Bị từ chối', 'do'], DA_RUT: ['Đã rút', ''] };
const S = { tab: 'lich', he: 'CHINH_QUY', tuan: '', conCho: false, toi: null, lich: null };
const app = $('#app');

khiHetPhien = () => { S.toi = null; veDangNhap(); };

// ---------- Vào trang bằng mã ----------

function veDangNhap() {
  const tin = h('p.phu', { role: 'status' });
  let hen = null;
  const nutMa = nut('Gửi mã', async () => {
    const o = $('#o-email');
    if (!o.reportValidity()) return;
    const r = await gui('auth/email-code', { email: o.value });
    thay(tin, `Đã gửi mã đến ${r.email}, có hiệu lực ${r.phut} phút.`);
    $('#o-ma').focus();
    let con = 60;
    clearInterval(hen);
    nutMa.disabled = true;
    // chay() mở lại nút khi việc xong, nên đặt đếm ngược ở lượt sau.
    setTimeout(() => { const dem = () => { nutMa.disabled = con > 0; thay(nutMa, con > 0 ? `Gửi lại sau ${con} giây` : 'Gửi lại mã'); if (con > 0) con--; else if (!con) clearInterval(hen); }; dem(); hen = setInterval(dem, 1000); });
  });
  thay(app, khungNgoai('Lịch coi thi của cán bộ',
    formTrang([{ k: 'email', ten: 'Email trường', kieu: 'email', can: true, auto: 'email', mau: `ten@${DUOI_EMAIL}` }, h('div', nutMa, tin),
      { k: 'ma', ten: 'Mã 4 số', can: true, auto: 'one-time-code', inputmode: 'numeric', pattern: '[0-9]{4}', goiY: `Mã gửi từ ${NGUOI_GUI()}, nếu chưa thấy hãy xem mục Thư rác.` }],
    'Vào', async (d) => { await gui('auth/verify-email', d); await vao(); })));
}

// ---------- Trang chính ----------

const taiDuLieu = async () => { [S.toi, S.lich] = await Promise.all([lay('me'), lay('me/exam-slots')]); };
const dauTuan = (n) => congNgay(n, -((new Date(`${n}T00:00:00`).getDay() + 6) % 7));
async function vao() {
  await taiDuLieu();
  if (!S.lich.ca.some((c) => c.he === S.he && !c.da_qua)) S.he = 'CT_KHAC';
  S.tuan = '';
  ve();
}
async function taiLai() { await taiDuLieu(); ve(); }
function ve() {
  const cho = S.toi.yeu_cau.filter((y) => y.trang_thai === 'CHO').length;
  const tabs = { lich: 'Lịch thi', 'cua-toi': 'Ca của tôi', 'yeu-cau': `Yêu cầu của tôi${cho ? ` (${cho})` : ''}` };
  thay(app, h('header.dau', logoTruong(), h('div.ten-trang', dauDonVi(), h('h1', 'Lịch coi thi của cán bộ')), h('div.nguoi', h('span', S.toi.can_bo ? `${S.toi.can_bo.ho_ten} (${S.toi.can_bo.ma_can_bo})` : S.toi.email), nut('Đăng xuất', dangXuat, 'nho'))),
  h('nav.the-tab', { 'aria-label': 'Mục của trang' }, Object.entries(tabs).map(([k, t]) => h('button', { type: 'button', 'aria-current': S.tab === k ? 'page' : null, onclick: () => { S.tab = k; ve(); } }, t))),
  h('main.noi-dung', S.toi.khai && h('p.luu-y', 'Thông tin cán bộ của bạn đang chờ quản trị viên xác nhận. Bạn sẽ nhận email khi xong.'), S.tab === 'cua-toi' ? veCuaToi() : S.tab === 'lich' ? veLich() : veYeuCau()), chanTrang());
}
function veCuaToi() {
  const toi = S.toi.phan_cong.filter((p) => !p.da_qua);
  const qua = S.toi.phan_cong.filter((p) => p.da_qua).reverse();
  const dong = (p) => h('li.the.ca', h('div.dau-ca', nhanCa(p), p.vai_tro === 'DU_PHONG' && huyHieu('Dự phòng', 'lam'), p.cho_thay_nguoi && huyHieu('Đã nhận yêu cầu hủy, đang tìm người thay', 'vang'), choCua(p) && huyHieu('Đang chờ duyệt hủy', 'vang')),
    h('p.gio-ca', h('strong', `${thuCua(p.ngay_thi)}, ${ngayVn(p.ngay_thi)}`), ` · ca ${p.ca_thi_ma} · ${khoangGio(p)}`, p.phong_thi && ` · phòng ${p.phong_thi}`), h('p.phu', HE[p.he]),
    !p.da_qua && !p.cho_thay_nguoi && !choCua(p) && nut('Xin hủy', () => xinHuy(p), 'nguy'));
  return [h('h2', 'Các ca sắp tới'), toi.length ? h('ul.ds', toi.map(dong)) : trong('Bạn chưa có ca coi thi nào sắp tới. Xem mục Lịch thi để đăng ký.'),
    qua.length > 0 && h('details', h('summary', `Các ca đã qua (${qua.length})`), h('ul.ds', qua.map(dong))), chuGiai()];
}
const choCua = (p) => S.toi.yeu_cau.some((y) => y.trang_thai === 'CHO' && y.yeu_cau === 'HUY_CA' && y.phan_cong_id === p.id);
const choDangKy = (c) => S.toi.yeu_cau.some((y) => y.trang_thai === 'CHO' && y.yeu_cau === 'DANG_KY' && y.nhan_ca === c.nhan_ca && y.ngay_thi === c.ngay_thi);

// ---------- Lịch theo tuần ----------

function veLich() {
  const cua = S.lich.ca.filter((c) => c.he === S.he);
  const tuan = [...new Set(cua.map((c) => dauTuan(c.ngay_thi)))].sort();
  const toi = cua.find((c) => !c.da_qua);
  if (!tuan.includes(S.tuan)) S.tuan = toi ? dauTuan(toi.ngay_thi) : tuan.at(-1) ?? '';
  const i = tuan.indexOf(S.tuan);
  const den = (k) => { S.tuan = tuan[k]; ve(); };
  const dem = (he) => S.lich.ca.filter((c) => c.he === he && !c.da_qua).length;
  const ngay = S.tuan ? [0, 1, 2, 3, 4, 5, 6].map((k) => congNgay(S.tuan, k)) : [];
  return [h('div.the-he', { role: 'tablist' }, Object.entries(HE).map(([k, t]) => h('button', { type: 'button', role: 'tab', 'aria-selected': String(S.he === k), lop: k === 'CHINH_QUY' ? 'dt' : 'ct', onclick: () => { S.he = k; S.tuan = ''; ve(); } }, `${t} (${dem(k)} ca sắp tới)`))),
    !tuan.length ? trong(`Chưa có lịch thi hệ ${HE[S.he].toLowerCase()}.`) : [
      h('div.bo-loc', nut('← Tuần trước', () => den(i - 1), '', { disabled: i < 1 }), h('strong', `${ngayVn(S.tuan)} đến ${ngayVn(congNgay(S.tuan, 6))}`), nut('Tuần sau →', () => den(i + 1), '', { disabled: i >= tuan.length - 1 }),
        h('label.o-tich', h('input', { type: 'checkbox', checked: S.conCho, onchange: (e) => { S.conCho = e.target.checked; ve(); } }), ' Chỉ ca tôi đăng ký được')),
      h('p.phu', 'Bấm vào ô trống để đăng ký coi phòng đó. Đăng ký có hiệu lực khi quản trị viên duyệt.'),
      h('div.tuan', ngay.map((n) => {
        const ds = cua.filter((c) => c.ngay_thi === n && (!S.conCho || (moDuoc(c) && c.phong.some((p) => p.con_trong > 0))));
        return h('section.cot-ngay', { lop: [ds.length ? '' : 'vang-ca', n === homNay() ? 'hom-nay' : ''].filter(Boolean).join(' ') }, h('h3', thuCua(n), h('span', ngayVn(n).slice(0, 5))), ds.map(veCa));
      })), chuGiai()]];
}
const moDuoc = (c) => !c.cua_toi && !c.trung && !c.da_qua && !choDangKy(c);
function veCa(c) {
  const tt = c.cua_toi ? { CHINH: ['Ca của tôi', 'luc'], DU_PHONG: ['Tôi dự phòng', 'lam'], CHO_THAY: ['Đang chờ người thay', 'vang'] }[c.cua_toi] : c.da_qua ? ['Đã qua', ''] : choDangKy(c) ? ['Đang chờ duyệt', 'vang'] : c.trung ? ['Trùng lịch của tôi', 'do'] : null;
  const mo = c.phong.filter((p) => p.con_trong !== null);
  return h('article.o-ca', { lop: c.da_qua ? 'qua' : '' }, h('p.gio-ca', h('strong', khoangGio(c)), ` · ca ${c.ca_thi_ma}`), nhanCa(c), tt && h('p', huyHieu(...tt), c.phong_cua_toi && ` phòng ${c.phong_cua_toi}`),
    !c.da_qua && (mo.length ? h('ul.phong', mo.map((p) => h('li', h('span', p.phong), h('span.cho', Array.from({ length: p.so_can }, (_, k) => (k < p.so_can - p.con_trong ? h('span.o-day', 'Đã có')
      : moDuoc(c) ? h('button.o-trong', { type: 'button', 'aria-label': `Đăng ký coi phòng ${p.phong}, ${c.nhan_ca}`, onclick: () => dangKy(c, p) }, '+ Trống') : h('span.o-day.trong-khoa', 'Trống'))))))) : h('p.phu', 'Chưa mở đăng ký: chờ danh sách phòng.')),
    mo.length > 0 && mo.length < c.phong.length && !c.da_qua && h('p.phu', `${c.phong.length - mo.length} phòng chưa mở đăng ký.`),
    h('details', h('summary', `${c.so_lop} lớp thi`), h('ul.lop', c.lop.map((l) => h('li', `${l.ma_mon}/${l.ma_lop} ${l.ten_mon} · ${khoangGio(l)}${l.phong_thi ? ` · phòng ${l.phong_thi}` : ''}`)))));
}
/** Lần đầu điền mã cán bộ, họ tên, số điện thoại; lần sau đã có sẵn. */
function dangKy(c, p) {
  const { can_bo: cb, khai } = S.toi;
  return hopForm('Đăng ký coi thi', [
    !cb && { k: 'ma_can_bo', ten: 'Mã số cán bộ (MSCB)', can: true, gt: khai?.ma_can_bo }, !cb && { k: 'ho_ten', ten: 'Họ và tên', can: true, auto: 'name', gt: khai?.ho_ten },
    { k: 'so_dien_thoai', ten: 'Số điện thoại cá nhân', kieu: 'tel', can: true, auto: 'tel', gt: cb?.so_dien_thoai ?? khai?.so_dien_thoai, goiY: 'Chỉ quản trị viên xem được.' }], async (d) => {
    await gui('me/requests', { ...d, loai: 'DANG_KY', ngay_thi: c.ngay_thi, ca_thi_ma: c.ca_thi_ma, loai_ky_thi: c.loai_ky_thi, he: c.he, ky_hieu_phu: c.ky_hieu_phu ?? '', phong: p.phong });
    await taiLai();
    bao(S.toi.can_bo ? 'Đã gửi đăng ký, đang chờ duyệt.' : 'Đã gửi đăng ký. Thông tin của bạn cần quản trị viên xác nhận.');
  }, { nutLuu: 'Gửi đăng ký', dau: [h('p', h('strong', `Phòng ${p.phong}`), ` · ${thuCua(c.ngay_thi)} ${ngayVn(c.ngay_thi)}, ${khoangGio(c)} `, nhanCa(c)), cb && h('p', `${cb.ho_ten} (${cb.ma_can_bo})`), h('p.phu', `Khi được duyệt, bạn nhận email từ ${NGUOI_GUI()}.`)] });
}
function xinHuy(p) {
  const hc = S.toi.gio_hanh_chinh.khung;
  const ngoai = hc.length && !S.toi.dang_trong_gio;
  return hoiLyDo('Xin hủy ca', async (d) => { await gui('me/requests', { loai: 'HUY_CA', phan_cong_id: p.id, ly_do: d.ly_do }); bao('Đã gửi yêu cầu hủy ca.'); S.tab = 'yeu-cau'; await taiLai(); }, {
    nutLuu: 'Gửi yêu cầu hủy', kieu: 'nguy', dau: [h('p', nhanCa(p), ` ${thuCua(p.ngay_thi)} ${ngayVn(p.ngay_thi)}, ${khoangGio(p)}`),
      ngoai && h('p.luu-y.canh', 'Bây giờ là ngoài giờ hành chính. Yêu cầu hủy phải gửi trong giờ hành chính, nếu gửi lúc này thì quản trị viên quyết định có nhận hay không. Giờ hành chính: ', moTaGio(hc), '.'),
      h('p.phu', `Ca chỉ được hủy khi quản trị viên chấp nhận. Khi đó bạn nhận email từ ${NGUOI_GUI()}.`)] });
}
const moTaGio = (k) => k.map((x) => `${THU[x.thu_trong_tuan % 7]} ${gioVn(x.gio_bat_dau)}–${gioVn(x.gio_ket_thuc)}`).join('; ');
function veYeuCau() {
  return [h('h2', 'Yêu cầu của tôi'), S.toi.yeu_cau.length ? h('ul.ds', S.toi.yeu_cau.map((y) => h('li.the.ca',
    h('div.dau-ca', huyHieu(...TT_YC[y.trang_thai]), nhanCa(y), y.ngoai_gio && huyHieu('Gửi ngoài giờ hành chính', 'vang')),
    h('p', h('strong', y.yeu_cau === 'HUY_CA' ? 'Xin hủy ca' : 'Đăng ký coi thi'), y.phong_thi && ` · phòng ${y.phong_thi}`, ` · ${thuCua(y.ngay_thi)} ${ngayVn(y.ngay_thi)}, ${gioVn(y.gio_cua_ca[0])}–${gioVn(y.gio_cua_ca[1])}`),
    y.ly_do && h('p', 'Nội dung bạn gửi: ', y.ly_do), y.phan_hoi && h('p.luu-y.canh', 'Lý do từ chối: ', y.phan_hoi), h('p.phu', `Gửi lúc ${lucVn(y.gui_luc)}`),
    y.trang_thai === 'CHO' && nut('Rút yêu cầu', async () => { await gui(`me/requests/${y.id}/withdraw`); bao('Đã rút yêu cầu.'); await taiLai(); })))) : trong('Bạn chưa gửi yêu cầu nào.')];
}

(async () => {
  try {
    const u = await lay('auth/me');
    if (u.vai_tro !== 'CAN_BO') location.href = GOC;
    else await vao();
  } catch (e) {
    if (e.http !== 401) thay(app, khungNgoai('Lịch coi thi của cán bộ', h('p.luu-y.canh', e.message ?? 'Không tải được trang.'), nut('Thử lại', () => location.reload())));
  }
})();
