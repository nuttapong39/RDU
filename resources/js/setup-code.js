// The setup wizard's first page: show whose facility code was typed and ask before going on. Bundled (not a CDN)
// because a hospital server may have no internet.
import Swal from 'sweetalert2';

const found = document.getElementById('found-facility');

if (found) {
    const facility = JSON.parse(found.dataset.foundFacility);
    const form = document.getElementById('facility-code-form');

    Swal.fire({
        icon: facility.name ? 'success' : 'question',
        // titleText and text, never html: nothing here is markup
        titleText: facility.name ?? 'ไม่พบชื่อสถานบริการ',
        text: facility.name
            ? `รหัส ${facility.hospcode} · จังหวัด${facility.provinceName}`
            : `รหัส ${facility.hospcode} ไม่อยู่ในรายชื่อ ถ้ารหัสถูกต้อง ไปต่อได้แล้วกรอกชื่อในขั้นข้อมูลสถานบริการ`,
        confirmButtonText: 'ถูกต้อง ไปขั้นตอนต่อไป',
        cancelButtonText: 'แก้รหัส',
        showCancelButton: true,
        confirmButtonColor: '#4F46E5',
        returnFocus: false,
    }).then(({ isConfirmed }) => {
        if (isConfirmed) {
            form.elements.confirmed.value = '1';
            form.submit();
        } else {
            form.elements.code.select();
        }
    });
}
