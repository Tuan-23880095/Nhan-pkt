// Trang của cán bộ coi thi: đăng nhập, đăng ký bằng mã gửi qua email, xem lịch, xin hủy ca, đăng ký coi thêm.
'use strict';

const GHI_CHU_MA = () => `Mã kiểm chứng sẽ được gửi từ địa chỉ ${DIA_CHI_GUI || '(chưa cấu hình)'}. Đây là email tự động của hệ thống quản lý lịch coi thi. Nếu chưa thấy thư, hãy kiểm tra mục Thư rác. Chỉ nhập mã trên trang này. Chúng tôi không bao giờ hỏi mật khẩu của bạn qua email.`;
const GHI_CHU_YC = (dau) => `${dau}; khi đó bạn sẽ nhận email tự động từ ${DIA_CHI_GUI || '(chưa cấu hình)'}. Nếu yêu cầu bị từ chối, bạn xem lý do ở mục Yêu cầu của tôi.`;
const TT_YC = { CHO: ['Đang chờ', 'vang'], CHAP_NHAN: ['Đã chấp nhận', 'luc'], KHONG_NHAN: ['Bị từ chối', 'do'], DA_RUT: ['Đã rút', ''] };
const S = { tab: 'cua-toi', he: 'CHINH_QUY', loc: { ngay: '', ranh: false, ky: '', qua: false }, toi: null, lich: null };
const app = $('#app');

khiHetPhien = () => { S.toi = null; veDangNhap(); };

// ---------- Chưa đăng nhập ----------

function veDangNhap(loi = null) {
  thay(app, khungNgoai('Lịch coi thi của cán bộ', loi && h('p.luu-y', loi),
    formTrang([{ k: 'ten_dang_nhap', ten: 'Email trường', kieu: 'email', can: true, auto: 'username', mau: `ten@${DUOI_EMAIL}` }, { k: 'mat_khau', ten: 'Mật khẩu của trang này', kieu: 'password', can: true, auto: 'current-password' }],
      'Đăng nhập', async (d) => {
        const u = await gui('auth/login', d);
        if (u.vai_tro !== 'CAN_BO') location.href = GOC;
        else await vao();
      }),
    h('div.hang-nut.doi', nut('Đăng ký tài khoản', () => veDangKy(false)), nut('Quên mật khẩu', () => veDangKy(true)))));
}
function veDangKy(quen) {
  const tieuDe = quen ? 'Đặt lại mật khẩu' : 'Đăng ký tài khoản';
  thay(app, khungNgoai(tieuDe, h('p.buoc', 'Bước 1 trên 3: nhập email trường'), h('p.luu-y', GHI_CHU_MA()),
    formTrang([{ k: 'email', ten: 'Email trường', kieu: 'email', can: true, auto: 'email', mau: `ten@${DUOI_EMAIL}`, goiY: `Chỉ nhận email có đuôi @${DUOI_EMAIL}.` }], 'Gửi mã', async (d) => {
      const r = await gui('auth/email-code', d);
      veNhapMa(tieuDe, r.email, r.phut);
    }),
    !quen && h('p.phu', 'Các thao tác trên trang (đăng nhập, xin hủy, đăng ký ca) được ghi vào nhật ký cùng thời điểm, địa chỉ mạng và loại trình duyệt để đối chiếu khi cần.'),
    nut('Quay lại đăng nhập', () => veDangNhap(), 'phu-nut')));
}
function veNhapMa(tieuDe, email, phut) {
  const lai = nut('Gửi lại mã', async () => { await gui('auth/email-code', { email }); bao('Đã gửi mã mới. Mã trước không còn dùng được.'); }, 'phu-nut');
  thay(app, khungNgoai(tieuDe, h('p.buoc', 'Bước 2 trên 3: nhập mã kiểm chứng'), h('p', 'Mã 6 số đã được gửi đến ', h('strong', email), `, có hiệu lực ${phut} phút.`), h('p.luu-y', GHI_CHU_MA()),
    formTrang([{ k: 'ma', ten: 'Mã kiểm chứng', can: true, auto: 'one-time-code', inputmode: 'numeric', pattern: '[0-9 ]{6,8}' }], 'Xác nhận mã', async (d) => {
      const r = await gui('auth/verify-email', { email, ma: d.ma });
      veDatMatKhau(tieuDe, email, r);
    }), lai, nut('Dùng email khác', () => veDangKy(tieuDe !== 'Đăng ký tài khoản'), 'phu-nut')));
}
function veDatMatKhau(tieuDe, email, r) {
  const moi = !r.da_co && !r.ho_ten;
  thay(app, khungNgoai(tieuDe, h('p.buoc', 'Bước 3 trên 3: đặt mật khẩu'), r.ho_ten && h('p', 'Xin chào ', h('strong', r.ho_ten), '.'),
    moi && h('p', 'Email này chưa có trong danh mục cán bộ. Hãy khai mã cán bộ và họ tên, quản trị viên sẽ xác nhận trước khi bạn dùng được trang.'),
    formDatMatKhau('Hoàn tất', async (d) => {
      const x = await gui('auth/complete', { email, ve: r.ve, mat_khau_moi: d.mk1, ma_can_bo: d.ma_can_bo, ho_ten: d.ho_ten });
      if (x.trang_thai === 'HOAT_DONG') await vao();
      else veDangNhap(`Đã nhận đăng ký. Khi quản trị viên xác nhận, bạn sẽ nhận email từ ${DIA_CHI_GUI} và đăng nhập được.`);
    }, moi ? [{ k: 'ma_can_bo', ten: 'Mã cán bộ', can: true }, { k: 'ho_ten', ten: 'Họ và tên', can: true }] : [])));
}

// ---------- Trang chính ----------

async function vao() {
  [S.toi, S.lich] = await Promise.all([lay('me'), lay('me/exam-slots')]);
  if (!S.lich.ca.some((c) => c.he === S.he && !c.da_qua)) S.he = 'CT_KHAC';
  S.loc.ky = [...new Set(S.lich.ca.map((c) => c.hoc_ky).filter(Boolean))].at(-1) ?? '';
  ve();
}
async function taiLai() {
  [S.toi, S.lich] = await Promise.all([lay('me'), lay('me/exam-slots')]);
  ve();
}
function ve() {
  const cho = S.toi.yeu_cau.filter((y) => y.trang_thai === 'CHO').length;
  const tabs = { 'cua-toi': 'Ca của tôi', lich: 'Lịch thi học kỳ', 'yeu-cau': `Yêu cầu của tôi${cho ? ` (${cho})` : ''}` };
  thay(app, h('header.dau', logoTruong(), h('div.ten-trang', dauDonVi(), h('h1', 'Lịch coi thi của cán bộ')), h('div.nguoi', h('span', `${S.toi.can_bo.ho_ten} (${S.toi.can_bo.ma_can_bo})`),
    nut('Đổi mật khẩu', hopDoiMatKhau, 'nho'), nut('Đăng xuất', dangXuat, 'nho'))),
  h('nav.the-tab', { 'aria-label': 'Mục của trang' }, Object.entries(tabs).map(([k, t]) => h('button', { type: 'button', 'aria-current': S.tab === k ? 'page' : null, onclick: () => { S.tab = k; ve(); } }, t))),
  h('main.noi-dung', S.tab === 'cua-toi' ? veCuaToi() : S.tab === 'lich' ? veLich() : veYeuCau()), chanTrang());
}
function veCuaToi() {
  const toi = S.toi.phan_cong.filter((p) => !p.da_qua);
  const qua = S.toi.phan_cong.filter((p) => p.da_qua).reverse();
  const dong = (p) => h('li.the.ca', h('div.dau-ca', nhanCa(p), p.vai_tro === 'DU_PHONG' && huyHieu('Dự phòng', 'lam'), p.cho_thay_nguoi && huyHieu('Đã nhận yêu cầu hủy, đang tìm người thay', 'vang'), choCua(p) && huyHieu('Đang chờ duyệt hủy', 'vang')),
    h('p.gio-ca', h('strong', `${thuCua(p.ngay_thi)}, ${ngayVn(p.ngay_thi)}`), ` · ca ${p.ca_thi_ma} · ${khoangGio(p)}`, p.phong_thi && ` · phòng ${p.phong_thi}`), h('p.phu', HE[p.he]),
    !p.da_qua && !p.cho_thay_nguoi && !choCua(p) && nut('Xin hủy', () => xinHuy(p), 'nguy'));
  return [h('h2', 'Các ca sắp tới'), toi.length ? h('ul.ds', toi.map(dong)) : trong('Bạn chưa có ca coi thi nào sắp tới. Xem mục Lịch thi học kỳ để đăng ký.'),
    qua.length > 0 && h('details', h('summary', `Các ca đã qua (${qua.length})`), h('ul.ds', qua.map(dong))), chuGiai()];
}
const choCua = (p) => S.toi.yeu_cau.some((y) => y.trang_thai === 'CHO' && y.yeu_cau === 'HUY_CA' && y.phan_cong_id === p.id);
const choDangKy = (c) => S.toi.yeu_cau.some((y) => y.trang_thai === 'CHO' && y.yeu_cau === 'DANG_KY' && y.nhan_ca === c.nhan_ca && y.ngay_thi === c.ngay_thi);

function veLich() {
  const L = S.loc;
  const kys = [...new Set(S.lich.ca.map((c) => c.hoc_ky).filter(Boolean))];
  const ca = S.lich.ca.filter((c) => c.he === S.he && (!L.ky || c.hoc_ky === L.ky) && (!L.ngay || c.ngay_thi === L.ngay) && (L.qua || !c.da_qua || L.ngay) && (!L.ranh || (!c.trung && !c.cua_toi && !c.da_qua)));
  const dem = (he) => S.lich.ca.filter((c) => c.he === he && (!L.ky || c.hoc_ky === L.ky)).length;
  const ngay = Map.groupBy ? Map.groupBy(ca, (c) => c.ngay_thi) : ca.reduce((m, c) => m.set(c.ngay_thi, [...(m.get(c.ngay_thi) ?? []), c]), new Map());
  return [h('div.the-he', { role: 'tablist' }, Object.entries(HE).map(([k, t]) => h('button', { type: 'button', role: 'tab', 'aria-selected': String(S.he === k), lop: k === 'CHINH_QUY' ? 'dt' : 'ct', onclick: () => { S.he = k; ve(); } }, `${t} (${dem(k)} ca)`))),
    h('div.bo-loc', kys.length > 1 && h('label', 'Học kỳ ', h('select', { value: L.ky, onchange: (e) => { L.ky = e.target.value; ve(); } }, kys.map((k) => h('option', { value: k }, k)))),
      h('label', 'Ngày ', h('input', { type: 'date', value: L.ngay, onchange: (e) => { L.ngay = e.target.value; ve(); } })),
      h('label.o-tich', h('input', { type: 'checkbox', checked: L.ranh, onchange: (e) => { L.ranh = e.target.checked; ve(); } }), ' Chỉ ca tôi rảnh'),
      h('label.o-tich', h('input', { type: 'checkbox', checked: L.qua, onchange: (e) => { L.qua = e.target.checked; ve(); } }), ' Cả ca đã qua')),
    chuGiai(),
    ca.length ? [...ngay].map(([n, ds]) => h('section.ngay', h('h3', `${thuCua(n)}, ${ngayVn(n)}`), h('ul.ds', ds.map(dongCa)))) : trong(dem(S.he) ? 'Không có ca nào hợp với bộ lọc.' : `Chưa có lịch thi hệ ${HE[S.he].toLowerCase()} cho học kỳ này.`)];
}
function dongCa(c) {
  const cua = c.cua_toi && { CHINH: ['Ca của tôi', 'luc'], DU_PHONG: ['Tôi dự phòng', 'lam'], CHO_THAY: ['Đang chờ người thay', 'vang'] }[c.cua_toi];
  const cho = choDangKy(c);
  const duoc = !c.cua_toi && !c.trung && !c.da_qua && !cho;
  return h('li.the.ca', h('div.dau-ca', nhanCa(c), cua ? huyHieu(...cua) : c.da_qua ? huyHieu('Đã qua') : cho ? huyHieu('Đang chờ duyệt', 'vang') : c.trung ? huyHieu('Trùng lịch', 'do') : huyHieu('Có thể đăng ký', 'luc')),
    h('p.gio-ca', `Ca ${c.ca_thi_ma} · `, h('strong', khoangGio(c)), ` · ${c.so_lop} lớp`),
    h('details', h('summary', 'Các lớp thi'), h('ul.lop', c.lop.map((l) => h('li', `${l.ma_mon}/${l.ma_lop} ${l.ten_mon} · ${khoangGio(l)}${l.phong_thi ? ` · phòng ${l.phong_thi}` : ''}`)))),
    duoc && nut('Đăng ký coi ca này', () => dangKy(c), 'chinh'));
}
function xinHuy(p) {
  const hc = S.toi.gio_hanh_chinh.khung;
  const ngoai = hc.length && !S.toi.dang_trong_gio;
  return hoiLyDo('Xin hủy ca', async (d) => { await gui('me/requests', { loai: 'HUY_CA', phan_cong_id: p.id, ly_do: d.ly_do }); bao('Đã gửi yêu cầu hủy ca.'); S.tab = 'yeu-cau'; await taiLai(); }, {
    nutLuu: 'Gửi yêu cầu hủy', kieu: 'nguy', dau: [h('p', nhanCa(p), ` ${thuCua(p.ngay_thi)} ${ngayVn(p.ngay_thi)}, ${khoangGio(p)}`),
      ngoai && h('p.luu-y.canh', 'Bây giờ là ngoài giờ hành chính. Yêu cầu hủy phải gửi trong giờ hành chính, nếu gửi lúc này thì quản trị viên quyết định có nhận hay không. Giờ hành chính: ', moTaGio(hc), '.'),
      h('p.luu-y', GHI_CHU_YC('Yêu cầu hủy ca sẽ được gửi đến quản trị viên. Ca chỉ được hủy khi quản trị viên chấp nhận'))] });
}
const moTaGio = (k) => k.map((x) => `${THU[x.thu_trong_tuan % 7]} ${gioVn(x.gio_bat_dau)}–${gioVn(x.gio_ket_thuc)}`).join('; ');
function dangKy(c) {
  return hopForm('Đăng ký coi ca này', [{ k: 'ly_do', ten: 'Lời nhắn cho quản trị viên', kieu: 'dai', dong: 2 }], async (d) => {
    await gui('me/requests', { loai: 'DANG_KY', ngay_thi: c.ngay_thi, ca_thi_ma: c.ca_thi_ma, loai_ky_thi: c.loai_ky_thi, he: c.he, ky_hieu_phu: c.ky_hieu_phu ?? '', ly_do: d.ly_do });
    bao('Đã gửi đăng ký.');
    S.tab = 'yeu-cau';
    await taiLai();
  }, { nutLuu: 'Gửi đăng ký', dau: [h('p', nhanCa(c), ` ${thuCua(c.ngay_thi)} ${ngayVn(c.ngay_thi)}, ${khoangGio(c)}`), h('p.luu-y', GHI_CHU_YC('Đăng ký sẽ được gửi đến quản trị viên. Bạn chỉ có ca này khi quản trị viên chấp nhận'))] });
}
function veYeuCau() {
  return [h('h2', 'Yêu cầu của tôi'), S.toi.yeu_cau.length ? h('ul.ds', S.toi.yeu_cau.map((y) => h('li.the.ca',
    h('div.dau-ca', huyHieu(...TT_YC[y.trang_thai]), nhanCa(y), y.ngoai_gio && huyHieu('Gửi ngoài giờ hành chính', 'vang')),
    h('p', h('strong', y.yeu_cau === 'HUY_CA' ? 'Xin hủy ca' : 'Đăng ký coi thêm'), ` · ${thuCua(y.ngay_thi)} ${ngayVn(y.ngay_thi)}, ${gioVn(y.gio_cua_ca[0])}–${gioVn(y.gio_cua_ca[1])}`),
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
