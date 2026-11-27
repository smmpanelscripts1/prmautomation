<script>
(function () {
  try {
    var menu = document.querySelector('.main-sidebar .sidebar-menu');
    if (!menu || document.getElementById('prm-automation-nav')) return;

    var li = document.createElement('li');
    li.id = 'prm-automation-nav';
    if (location.pathname.indexOf('/admin/extensions/prmautomation') === 0) {
      li.className = 'active';
    }
    li.innerHTML =
      '<a href="/admin/extensions/prmautomation">' +
      '<i class="fa fa-magic"></i> <span>PRM Automation</span>' +
      '</a>';

    var headers = menu.querySelectorAll('li.header');
    var management = null;
    for (var i = 0; i < headers.length; i++) {
      if ((headers[i].textContent || '').toUpperCase().indexOf('MANAGEMENT') !== -1) {
        management = headers[i];
        break;
      }
    }
    if (management && management.nextSibling) {
      menu.insertBefore(li, management.nextSibling);
    } else {
      menu.appendChild(li);
    }
  } catch (e) {}
})();
</script>
