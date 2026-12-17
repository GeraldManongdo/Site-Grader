function sgMode() {
  var folder = document.querySelector('input[name="mode"]:checked')?.value === 'folder';
  var url = document.getElementById('m-url');
  var zip = document.getElementById('m-folder');
  if (url) url.style.display = folder ? 'none' : '';
  if (zip) zip.style.display = folder ? '' : 'none';
}

document.addEventListener('DOMContentLoaded', function () {
  var log = document.getElementById('log');
  if (log && document.querySelector('.report-layout')) {
    log.style.display = 'none';
  }
});
