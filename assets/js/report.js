window.sgFilter = function (severity) {
  document.querySelectorAll('details.issue').forEach(function (detail) {
    detail.style.display = severity === 'all' || detail.dataset.sev === severity ? '' : 'none';
  });
};

window.sgToggle = function (open) {
  document.querySelectorAll('details.issue').forEach(function (detail) {
    if (detail.style.display !== 'none') detail.open = open;
  });
};

document.addEventListener('DOMContentLoaded', function () {
  var pagesSearch = document.getElementById('pages-search');
  var pagesScore = document.getElementById('pages-score');
  function filterPages() {
    var table = document.querySelector('[data-report-section="pages"] table');
    if (!table) return;
    var query = pagesSearch ? pagesSearch.value.trim().toLowerCase() : '';
    var scoreGroup = pagesScore ? pagesScore.value : '';
    table.querySelectorAll('tbody tr').forEach(function (row) {
      var text = row.textContent.toLowerCase();
      var score = parseInt(row.cells[1] ? row.cells[1].textContent : '', 10);
      var group = score >= 80 ? 'good' : (score >= 60 ? 'warning' : 'critical');
      row.hidden = (!query || text.includes(query)) && (!scoreGroup || group === scoreGroup) ? false : true;
    });
  }
  if (pagesSearch) pagesSearch.addEventListener('input', filterPages);
  if (pagesScore) pagesScore.addEventListener('change', filterPages);

  var structureSvg = document.getElementById('structure-map-svg');
  var graphDataElement = document.getElementById('structure-graph-data');
  if (structureSvg && graphDataElement) {
    var graph = JSON.parse(graphDataElement.textContent || '{"nodes":[],"edges":[]}');
    var NS = 'http://www.w3.org/2000/svg';
    var width = 2200, height = 1000, zoom = 1;
    var panX = 0, panY = 0;
    var positions = {}, depthGroups = {};
    graph.nodes.forEach(function (node) {
      var key = node.depth === null ? 'Unknown' : String(node.depth);
      if (!depthGroups[key]) depthGroups[key] = [];
      depthGroups[key].push(node);
    });
    var depthKeys = Object.keys(depthGroups).sort(function (a, b) {
      if (a === 'Unknown') return 1;
      if (b === 'Unknown') return -1;
      return Number(a) - Number(b);
    });
    var knownDepths = depthKeys.filter(function (key) { return key !== 'Unknown'; });
    var levelByDepth = {};
    knownDepths.forEach(function (key, level) { levelByDepth[key] = level; });
    var rowGap = knownDepths.length > 6 ? 210 : 170;
    var maxKnownCount = knownDepths.reduce(function (max, key) { return Math.max(max, depthGroups[key].length); }, 0);
    width = Math.max(width, maxKnownCount * 230 + 300);
    height = Math.max(height, (knownDepths.length + 2) * rowGap + 240);
    knownDepths.forEach(function (key) {
      var row = levelByDepth[key];
      var group = depthGroups[key];
      var spacing = group.length > 1 ? Math.max(230, (width - 300) / Math.max(1, group.length - 1)) : 0;
      var start = group.length > 1 ? (width - spacing * (group.length - 1)) / 2 : width / 2;
      group.forEach(function (node, index) {
        positions[node.url] = {x:group.length > 1 ? start + index * spacing : width / 2, y:82 + row * rowGap};
      });
    });
    if (depthGroups.Unknown) {
      depthGroups.Unknown.forEach(function (node, index) {
        positions[node.url] = {x:90 + (index % 7) * 210, y:82 + (knownDepths.length + 1) * rowGap + Math.floor(index / 7) * 90};
      });
    }
    var graphBounds = (function () {
      var xs = [], ys = [];
      Object.keys(positions).forEach(function (url) { xs.push(positions[url].x); ys.push(positions[url].y); });
      var minX = xs.length ? Math.min.apply(null, xs) : 0;
      var maxX = xs.length ? Math.max.apply(null, xs) : width;
      var minY = ys.length ? Math.min.apply(null, ys) : 0;
      var maxY = ys.length ? Math.max.apply(null, ys) : height;
      return {minX:minX, maxX:maxX, minY:minY, maxY:maxY, centerX:(minX + maxX) / 2, centerY:(minY + maxY) / 2};
    })();
    var content = document.createElementNS(NS, 'g');
    content.setAttribute('id', 'structure-map-content'); structureSvg.appendChild(content);
    var defs = document.createElementNS(NS, 'defs');
    var marker = document.createElementNS(NS, 'marker');
    marker.setAttribute('id', 'structure-arrow');
    marker.setAttribute('markerWidth', '7');
    marker.setAttribute('markerHeight', '7');
    marker.setAttribute('refX', '6');
    marker.setAttribute('refY', '3.5');
    marker.setAttribute('orient', 'auto');
    marker.setAttribute('markerUnits', 'strokeWidth');
    var arrowHead = document.createElementNS(NS, 'path');
    arrowHead.setAttribute('d', 'M0,0 L7,3.5 L0,7 z');
    arrowHead.setAttribute('fill', '#87948f');
    marker.appendChild(arrowHead);
    defs.appendChild(marker);
    structureSvg.insertBefore(defs, content);
    var edgeCounts = {};
    graph.edges.forEach(function (edge) {
      var key = edge[0] + '\u001f' + edge[1];
      edgeCounts[key] = (edgeCounts[key] || 0) + 1;
    });
    function renderMap() {
      content.textContent = '';
      var search = (document.getElementById('structure-search')?.value || '').trim().toLowerCase();
      var depth = document.getElementById('structure-depth')?.value || '';
      var visible = {};
      graph.nodes.forEach(function (node) {
        if ((!search || node.url.toLowerCase().includes(search) || node.label.toLowerCase().includes(search)) && (!depth || String(node.depth) === depth)) visible[node.url] = true;
      });
      var childrenBySource = {};
      graph.edges.forEach(function (edge) {
        if (!visible[edge[0]] || !visible[edge[1]] || !positions[edge[0]] || !positions[edge[1]]) return;
        var source = positions[edge[0]], target = positions[edge[1]];
        var sourceNode = graph.nodes.find(function (node) { return node.url === edge[0]; });
        var targetNode = graph.nodes.find(function (node) { return node.url === edge[1]; });
        if (sourceNode && targetNode && sourceNode.depth !== null && targetNode.depth !== null && targetNode.depth === sourceNode.depth + 1) {
          if (!childrenBySource[edge[0]]) childrenBySource[edge[0]] = [];
          if (childrenBySource[edge[0]].indexOf(edge[1]) === -1) childrenBySource[edge[0]].push(edge[1]);
        }
      });
      Object.keys(childrenBySource).forEach(function (sourceUrl) {
        var source = positions[sourceUrl];
        var childUrls = childrenBySource[sourceUrl].filter(function (url) { return positions[url]; }).sort(function (a, b) { return positions[a].x - positions[b].x; });
        if (!childUrls.length) return;
        var targetY = positions[childUrls[0]].y;
        var busY = source.y + (targetY - source.y) * .58;
        if (targetY - source.y < 90) busY = source.y + 55;
        var sourceLine = document.createElementNS(NS, 'path');
        sourceLine.setAttribute('d', 'M ' + source.x + ' ' + (source.y + 27) + ' V ' + busY);
        sourceLine.setAttribute('fill', 'none'); sourceLine.setAttribute('stroke', '#87948f'); sourceLine.setAttribute('stroke-opacity', '.72'); sourceLine.setAttribute('stroke-width', '1.2');
        content.appendChild(sourceLine);
        if (childUrls.length > 1) {
          var trunk = document.createElementNS(NS, 'path');
          trunk.setAttribute('d', 'M ' + positions[childUrls[0]].x + ' ' + busY + ' H ' + positions[childUrls[childUrls.length - 1]].x);
          trunk.setAttribute('fill', 'none'); trunk.setAttribute('stroke', '#87948f'); trunk.setAttribute('stroke-opacity', '.72'); trunk.setAttribute('stroke-width', '1.2');
          content.appendChild(trunk);
        }
        childUrls.forEach(function (childUrl) {
          var child = positions[childUrl];
          var childLine = document.createElementNS(NS, 'path');
          childLine.setAttribute('d', 'M ' + child.x + ' ' + busY + ' V ' + (child.y - 27));
          childLine.setAttribute('fill', 'none'); childLine.setAttribute('stroke', '#87948f'); childLine.setAttribute('stroke-opacity', '.72'); childLine.setAttribute('stroke-width', '1.2');
          var sourceNode = graph.nodes.find(function (node) { return node.url === sourceUrl; });
          var targetNode = graph.nodes.find(function (node) { return node.url === childUrl; });
          if (sourceNode && targetNode && sourceNode.depth === 0 && targetNode.depth === 1) childLine.setAttribute('marker-end', 'url(#structure-arrow)');
          content.appendChild(childLine);
        });
      });
      var nodeCounts = {};
      graph.nodes.forEach(function (node) { nodeCounts[node.url] = 0; });
      graph.edges.forEach(function (edge) { if (visible[edge[0]] && visible[edge[1]]) nodeCounts[edge[0]] = (nodeCounts[edge[0]] || 0) + 1; });
      graph.nodes.forEach(function (node) {
        if (!visible[node.url]) return;
        var pos = positions[node.url];
        var group = document.createElementNS(NS, 'g');
        group.setAttribute('class', 'map-node'); group.setAttribute('transform', 'translate(' + pos.x + ',' + pos.y + ')');
        var rect = document.createElementNS(NS, 'rect');
        rect.setAttribute('x', '-92'); rect.setAttribute('y', '-27'); rect.setAttribute('width', '184'); rect.setAttribute('height', '54'); rect.setAttribute('rx', '10');
        var borderColors = ['#58a6ff', '#43c59e', '#f0b64d', '#a78bfa', '#ef7da8'];
        rect.setAttribute('fill', '#ffffff'); rect.setAttribute('stroke', node.depth === null ? '#94a39b' : borderColors[(node.depth || 0) % borderColors.length]); rect.setAttribute('stroke-width', '2');
        group.appendChild(rect);
        var label = document.createElementNS(NS, 'text');
        label.setAttribute('text-anchor', 'middle'); label.setAttribute('y', '-2'); label.setAttribute('font-size', '13'); label.setAttribute('font-weight', '750'); label.setAttribute('fill', '#18211d');
        label.textContent = node.label.length > 22 ? node.label.substring(0, 21) + '…' : node.label; group.appendChild(label);
        var depthLabel = document.createElementNS(NS, 'text');
        depthLabel.setAttribute('text-anchor', 'middle'); depthLabel.setAttribute('y', '14'); depthLabel.setAttribute('font-size', '11'); depthLabel.setAttribute('fill', '#68736d');
        depthLabel.textContent = node.depth === null ? 'Floating' : (node.depth === 0 ? 'Homepage' : (node.type || 'Page')); group.appendChild(depthLabel);
        group.style.cursor = 'pointer';
        group.addEventListener('click', function () { window.open(node.url, '_blank', 'noopener,noreferrer'); });
        content.appendChild(group);
      });
      if (depthGroups.Unknown && Object.keys(visible).some(function (url) { return graph.nodes.some(function (node) { return node.url === url && node.depth === null; }); })) {
        var floatingLabel = document.createElementNS(NS, 'text');
        floatingLabel.setAttribute('x', '90');
        floatingLabel.setAttribute('y', String(82 + (knownDepths.length + 1) * rowGap - 35));
        floatingLabel.setAttribute('fill', '#68736d');
        floatingLabel.setAttribute('font-size', '11');
        floatingLabel.setAttribute('font-weight', '700');
        floatingLabel.textContent = 'NO DEPTH';
        content.appendChild(floatingLabel);
      }
    }
    function setZoom(next) {
      zoom = Math.max(.35, Math.min(6, next));
      var vw = width / zoom, vh = height / zoom;
      structureSvg.setAttribute('viewBox', (panX + (width-vw)/2) + ' ' + (panY + (height-vh)/2) + ' ' + vw + ' ' + vh);
    }
    function centerGraph() {
      panX = graphBounds.centerX - width / 2;
      panY = graphBounds.centerY - height / 2;
    }
    function defaultZoom() {
      var largestDepthRow = knownDepths.reduce(function (largest, key) {
        return Math.max(largest, depthGroups[key].length);
      }, 0);
      if (knownDepths.length > 6) return largestDepthRow >= 20 ? 2.2 : 1.1;
      if (knownDepths.length > 4) return largestDepthRow >= 20 ? 3 : 1.35;
      if (largestDepthRow >= 20) return 5;
      if (largestDepthRow >= 10) return 3.5;
      if (largestDepthRow >= 5) return 2.5;
      return 1.4;
    }
    var dragging = false, dragStartX = 0, dragStartY = 0, panStartX = 0, panStartY = 0;
    structureSvg.style.cursor = 'grab';
    structureSvg.addEventListener('pointerdown', function (event) {
      if (event.target.closest && event.target.closest('.map-node')) return;
      dragging = true;
      dragStartX = event.clientX; dragStartY = event.clientY;
      panStartX = panX; panStartY = panY;
      structureSvg.setPointerCapture(event.pointerId);
      structureSvg.style.cursor = 'grabbing';
    });
    structureSvg.addEventListener('pointermove', function (event) {
      if (!dragging) return;
      var rect = structureSvg.getBoundingClientRect();
      panX = panStartX - (event.clientX - dragStartX) * (width / rect.width) / zoom;
      panY = panStartY - (event.clientY - dragStartY) * (height / rect.height) / zoom;
      setZoom(zoom);
    });
    function stopDrag() { dragging = false; structureSvg.style.cursor = 'grab'; }
    structureSvg.addEventListener('pointerup', stopDrag);
    structureSvg.addEventListener('pointercancel', stopDrag);
    document.getElementById('map-zoom-in')?.addEventListener('click', function () { setZoom(zoom + .25); });
    document.getElementById('map-zoom-out')?.addEventListener('click', function () { setZoom(zoom - .25); });
    document.getElementById('map-zoom-reset')?.addEventListener('click', function () { centerGraph(); setZoom(defaultZoom()); });
    document.getElementById('structure-search')?.addEventListener('input', renderMap);
    document.getElementById('structure-depth')?.addEventListener('change', renderMap);
    structureSvg.addEventListener('wheel', function (event) {
      if (!event.ctrlKey) return;
      event.preventDefault();
      setZoom(zoom + (event.deltaY < 0 ? .18 : -.18));
    }, {passive:false});
    centerGraph();
    setZoom(defaultZoom());
    renderMap();
  }

  document.querySelectorAll('.image-table-thumbnail, .image-large-preview img').forEach(function (image) {
    image.addEventListener('error', function () {
      image.style.display = 'none';
      var fallback = document.createElement('span');
      fallback.className = 'muted';
      fallback.textContent = 'Preview unavailable';
      image.parentNode.appendChild(fallback);
    });
  });

  var imageDrawer = document.querySelector('.image-drawer');
  var imageBackdrop = document.querySelector('.image-drawer-backdrop');
  function closeImageDrawer() {
    if (!imageDrawer) return;
    imageDrawer.classList.remove('open');
    imageDrawer.setAttribute('aria-hidden', 'true');
    if (imageBackdrop) imageBackdrop.hidden = true;
    imageDrawer.querySelectorAll('.image-drawer-panel').forEach(function (panel) { panel.hidden = true; });
  }
  document.querySelectorAll('.view-image-button').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!imageDrawer) return;
      imageDrawer.querySelectorAll('.image-drawer-panel').forEach(function (panel) {
        panel.hidden = panel.id !== 'image-' + button.dataset.imageKey;
      });
      imageDrawer.classList.add('open');
      imageDrawer.setAttribute('aria-hidden', 'false');
      if (imageBackdrop) imageBackdrop.hidden = false;
    });
  });
  document.querySelectorAll('.image-drawer-close').forEach(function (button) { button.addEventListener('click', closeImageDrawer); });
  if (imageBackdrop) imageBackdrop.addEventListener('click', closeImageDrawer);

  var imagesSearch = document.getElementById('images-search');
  var imagesStatus = document.getElementById('images-status');
  function filterImages() {
    if (!imagesSearch && !imagesStatus) return;
    var query = imagesSearch ? imagesSearch.value.trim().toLowerCase() : '';
    var status = imagesStatus ? imagesStatus.value : '';
    var table = document.querySelector('[data-report-section="images"] table');
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(function (row) {
      var text = row.textContent.toLowerCase();
      var statusText = (row.cells[4] ? row.cells[4].textContent : '').trim().toLowerCase();
      var isSuccess = /^([23]\d\d)$/.test(statusText) || statusText.includes('success');
      var matchesSearch = !query || text.includes(query);
      var matchesStatus = !status || (status === 'success' ? isSuccess : !isSuccess);
      row.hidden = !(matchesSearch && matchesStatus);
    });
  }
  if (imagesSearch) imagesSearch.addEventListener('input', filterImages);
  if (imagesStatus) imagesStatus.addEventListener('change', filterImages);

  var linkStatusDrawer = document.querySelector('.link-status-drawer');
  var linkStatusBackdrop = document.querySelector('.link-status-backdrop');
  function closeLinkStatus() {
    if (!linkStatusDrawer) return;
    linkStatusDrawer.classList.remove('open');
    linkStatusDrawer.setAttribute('aria-hidden', 'true');
    if (linkStatusBackdrop) linkStatusBackdrop.hidden = true;
    linkStatusDrawer.querySelectorAll('.link-status-panel').forEach(function (panel) { panel.hidden = true; });
  }
  document.querySelectorAll('.status-detail-button').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!linkStatusDrawer) return;
      linkStatusDrawer.querySelectorAll('.link-status-panel').forEach(function (panel) {
        panel.hidden = panel.id !== 'link-status-' + button.dataset.statusKey;
      });
      linkStatusDrawer.classList.add('open');
      linkStatusDrawer.setAttribute('aria-hidden', 'false');
      if (linkStatusBackdrop) linkStatusBackdrop.hidden = false;
    });
  });
  document.querySelectorAll('.link-status-close').forEach(function (button) { button.addEventListener('click', closeLinkStatus); });
  if (linkStatusBackdrop) linkStatusBackdrop.addEventListener('click', closeLinkStatus);
  document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeLinkStatus(); });

  function closeSourceDrawer() {
    if (!linkStatusDrawer) return;
    linkStatusDrawer.classList.remove('open');
    linkStatusDrawer.setAttribute('aria-hidden', 'true');
    if (linkStatusBackdrop) linkStatusBackdrop.hidden = true;
    linkStatusDrawer.querySelectorAll('.link-status-panel,.link-source-panel').forEach(function (panel) { panel.hidden = true; });
  }
  document.querySelectorAll('.source-detail-button').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!linkStatusDrawer) return;
      linkStatusDrawer.querySelectorAll('.link-status-panel,.link-source-panel').forEach(function (panel) {
        panel.hidden = panel.id !== 'link-source-' + button.dataset.sourceKey;
      });
      linkStatusDrawer.classList.add('open');
      linkStatusDrawer.setAttribute('aria-hidden', 'false');
      if (linkStatusBackdrop) linkStatusBackdrop.hidden = false;
    });
  });
  document.querySelectorAll('.link-source-close').forEach(function (button) { button.addEventListener('click', closeSourceDrawer); });

  var linksSearch = document.getElementById('links-search');
  var linksStatus = document.getElementById('links-status');
  function statusGroup(code) {
    code = parseInt(code, 10);
    if (code >= 200 && code < 300) return 'success';
    if (code >= 300 && code < 400) return 'redirect';
    return 'error';
  }
  function filterLinks() {
    if (!linksSearch && !linksStatus) return;
    var query = linksSearch ? linksSearch.value.trim().toLowerCase() : '';
    var group = linksStatus ? linksStatus.value : '';
    var table = document.querySelector('.links-toolbar')?.nextElementSibling?.querySelector('table');
    if (!table) table = document.querySelector('[data-report-section="links"] table');
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(function (row) {
      var text = row.textContent.toLowerCase();
      var statusCell = row.cells[2];
      var code = statusCell ? statusCell.textContent.trim() : '';
      var matchesSearch = !query || text.includes(query);
      var matchesStatus = !group || statusGroup(code) === group;
      row.hidden = !(matchesSearch && matchesStatus);
    });
  }
  if (linksSearch) linksSearch.addEventListener('input', filterLinks);
  if (linksStatus) linksStatus.addEventListener('change', filterLinks);

  var drawer = document.querySelector('.page-drawer');
  var backdrop = document.querySelector('.page-drawer-backdrop');
  function closeDrawer() {
    if (!drawer) return;
    drawer.classList.remove('open');
    drawer.setAttribute('aria-hidden', 'true');
    if (backdrop) backdrop.hidden = true;
    drawer.querySelectorAll('.page-drawer-panel').forEach(function (panel) { panel.hidden = true; });
  }
  function openDrawer(pageId) {
    if (!drawer) return;
    drawer.querySelectorAll('.page-drawer-panel').forEach(function (panel) {
      panel.hidden = panel.id !== 'page-' + pageId;
    });
    drawer.classList.add('open');
    drawer.setAttribute('aria-hidden', 'false');
    if (backdrop) backdrop.hidden = false;
  }
  document.querySelectorAll('.view-page-button').forEach(function (button) {
    button.addEventListener('click', function () { openDrawer(button.dataset.pageId); });
  });
  document.querySelectorAll('.drawer-close').forEach(function (button) {
    button.addEventListener('click', closeDrawer);
  });
  if (backdrop) backdrop.addEventListener('click', closeDrawer);
  document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeDrawer(); });

  var issueSearch = document.getElementById('issue-search');
  var issueSeverity = document.getElementById('issue-severity');
  function filterIssues() {
    if (!issueSearch && !issueSeverity) return;
    var query = issueSearch ? issueSearch.value.trim().toLowerCase() : '';
    var severity = issueSeverity ? issueSeverity.value : '';
    document.querySelectorAll('details.issue').forEach(function (issue) {
      var matchesSearch = !query || (issue.dataset.search || '').includes(query);
      var matchesSeverity = !severity || issue.dataset.sev === severity;
      issue.hidden = !(matchesSearch && matchesSeverity);
    });
  }
  if (issueSearch) issueSearch.addEventListener('input', filterIssues);
  if (issueSeverity) issueSeverity.addEventListener('change', filterIssues);

  document.querySelectorAll('table[data-table-tools="true"]').forEach(function (table) {
    if (table.dataset.enhanced) return;
    table.dataset.enhanced = '1';
    var controls = document.createElement('div');
    controls.className = 'table-controls';
    controls.innerHTML = '<input type="search" placeholder="Search table" aria-label="Search table">'
      + '<select aria-label="Filter table column"><option value="">Filter: all columns</option></select>'
      + '<input type="search" placeholder="Filter" aria-label="Filter table">';
    var headers = Array.from(table.querySelectorAll('thead th'));
    headers.forEach(function (header, index) {
      header.tabIndex = 0;
      header.dataset.column = index;
      header.title = 'Click to sort';
      var option = document.createElement('option');
      option.value = index;
      option.textContent = header.textContent.trim() || ('Column ' + (index + 1));
      controls.querySelector('select').appendChild(option);
    });
    var tableScroll = table.closest('.table-scroll');
    if (tableScroll && tableScroll.parentNode) tableScroll.parentNode.insertBefore(controls, tableScroll);
    else table.parentNode.insertBefore(controls, table);
    var search = controls.children[0];
    var column = controls.children[1];
    var filter = controls.children[2];
    function applyFilters() {
      var searchText = search.value.toLowerCase();
      var filterText = filter.value.toLowerCase();
      table.querySelectorAll('tbody tr').forEach(function (row) {
        var cells = Array.from(row.cells);
        var haystack = cells.map(function (cell) { return cell.textContent.toLowerCase(); }).join(' ');
        var selected = column.value === '' ? haystack : (cells[Number(column.value)] ? cells[Number(column.value)].textContent.toLowerCase() : '');
        row.hidden = !haystack.includes(searchText) || !(column.value === '' ? haystack.includes(filterText) : selected.includes(filterText));
      });
    }
    search.addEventListener('input', applyFilters);
    filter.addEventListener('input', applyFilters);
    column.addEventListener('change', applyFilters);
    headers.forEach(function (header) {
      function sortTable() {
        var index = Number(header.dataset.column);
        var direction = header.dataset.direction === 'asc' ? 'desc' : 'asc';
        headers.forEach(function (item) { item.dataset.direction = ''; });
        header.dataset.direction = direction;
        var body = table.tBodies[0];
        if (!body) return;
        var rows = Array.from(body.rows);
        rows.sort(function (a, b) {
          var av = (a.cells[index] ? a.cells[index].textContent : '').trim();
          var bv = (b.cells[index] ? b.cells[index].textContent : '').trim();
          var an = parseFloat(av.replace(/[^0-9.-]/g, ''));
          var bn = parseFloat(bv.replace(/[^0-9.-]/g, ''));
          var cmp = (!isNaN(an) && !isNaN(bn) && av !== '' && bv !== '') ? an - bn : av.localeCompare(bv);
          return direction === 'asc' ? cmp : -cmp;
        });
        rows.forEach(function (row) { body.appendChild(row); });
      }
      header.addEventListener('click', sortTable);
      header.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); sortTable(); }
      });
    });
  });

  document.querySelectorAll('table[data-table-sort="true"]:not([data-table-tools="true"])').forEach(function (table) {
    var headers = Array.from(table.querySelectorAll('thead th'));
    headers.forEach(function (header, index) {
      header.tabIndex = 0;
      header.dataset.column = index;
      header.title = 'Click to sort';
      function sortTable() {
        var direction = header.dataset.direction === 'asc' ? 'desc' : 'asc';
        headers.forEach(function (item) { item.dataset.direction = ''; });
        header.dataset.direction = direction;
        var body = table.tBodies[0];
        if (!body) return;
        var rows = Array.from(body.rows);
        rows.sort(function (a, b) {
          var av = (a.cells[index] ? a.cells[index].textContent : '').trim();
          var bv = (b.cells[index] ? b.cells[index].textContent : '').trim();
          var an = Number(av.replace(/[^0-9.-]/g, ''));
          var bn = Number(bv.replace(/[^0-9.-]/g, ''));
          var bothNumeric = av !== '' && bv !== '' && av === av.trim() && bv === bv.trim() && isFinite(an) && isFinite(bn);
          var cmp = bothNumeric ? an - bn : av.localeCompare(bv, undefined, {numeric:true, sensitivity:'base'});
          return direction === 'asc' ? cmp : -cmp;
        });
        rows.forEach(function (row) { body.appendChild(row); });
      }
      header.addEventListener('click', sortTable);
      header.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); sortTable(); }
      });
    });
  });

  var navLinks = document.querySelectorAll('.report-nav a');
});
