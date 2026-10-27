<?php
$dataDir = __DIR__ . '/data';
$visitsFile = $dataDir . '/visits.csv';
$copiesFile = $dataDir . '/copies.csv';

function parseCsv($filePath) {
    if (!file_exists($filePath)) return [];
    $rows = [];
    if (($handle = fopen($filePath, 'r')) !== false) {
        $header = fgetcsv($handle);
        if ($header) {
            $header = array_map('trim', $header);
            while (($data = fgetcsv($handle)) !== false) {
                if (count($data) === count($header)) {
                    $rows[] = array_combine($header, $data);
                }
            }
        }
        fclose($handle);
    }
    return $rows;
}

$visits = parseCsv($visitsFile);
$copies = parseCsv($copiesFile);

// Aggregate KPI numbers
$totalVisits = count($visits);
$totalCopies = count($copies);
$conversionRate = $totalVisits > 0 ? round(($totalCopies / $totalVisits) * 100, 1) : 0;

$uniqueIPs = count(array_unique(array_column($visits, 'IP')));

// Group visits by City
$citiesCount = [];
foreach ($visits as $v) {
    $city = !empty($v['City']) ? $v['City'] : 'Unknown';
    $citiesCount[$city] = ($citiesCount[$city] ?? 0) + 1;
}
arsort($citiesCount);
$topCities = array_slice($citiesCount, 0, 7, true);

// Group copies by Company Entity
$companyCount = [];
foreach ($copies as $c) {
    $comp = !empty($c['Company']) ? $c['Company'] : 'Other';
    $companyCount[$comp] = ($companyCount[$comp] ?? 0) + 1;
}
arsort($companyCount);

// Group activity by Date (Last 14 days)
$activityByDate = [];
foreach ($visits as $v) {
    $d = substr($v['Timestamp'], 0, 10);
    if (!isset($activityByDate[$d])) {
        $activityByDate[$d] = ['visits' => 0, 'copies' => 0];
    }
    $activityByDate[$d]['visits']++;
}
foreach ($copies as $c) {
    $d = substr($c['Timestamp'], 0, 10);
    if (!isset($activityByDate[$d])) {
        $activityByDate[$d] = ['visits' => 0, 'copies' => 0];
    }
    $activityByDate[$d]['copies']++;
}
ksort($activityByDate);
$recentDates = array_slice($activityByDate, -14, 14, true);

// Prepare copies in reverse chronological order
$recentCopies = array_reverse($copies);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uratex Signature Generator - Analytics</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --uratex-blue: #24388d;
            --accent-green: #10b981;
            --bg-gray: #f4f6f9;
            --card-bg: #ffffff;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --border: #e5e7eb;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg-gray);
            color: var(--text-dark);
            margin: 0;
            padding: 0;
        }
        header {
            background-color: var(--uratex-blue);
            color: white;
            padding: 1.25rem 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        header h1 { margin: 0; font-size: 1.4rem; }
        .btn-link {
            color: white;
            text-decoration: none;
            background: rgba(255,255,255,0.18);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: background 0.2s;
        }
        .btn-link:hover { background: rgba(255,255,255,0.3); }

        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }

        /* Metrics */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2rem;
        }
        .kpi-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 1.4rem 1.6rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.04);
            border: 1px solid var(--border);
        }
        .kpi-title {
            font-size: 0.85rem;
            text-transform: uppercase;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 0.4rem;
        }
        .kpi-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--uratex-blue);
        }

        /* Charts */
        .charts-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .charts-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .chart-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.04);
            border: 1px solid var(--border);
        }
        .chart-card h2 {
            margin: 0 0 1rem 0;
            font-size: 1.1rem;
            color: var(--uratex-blue);
        }

        /* Table */
        .table-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 14px rgba(0,0,0,0.04);
            border: 1px solid var(--border);
            margin-bottom: 2rem;
        }
        .table-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.25rem;
        }
        .table-header h2 { margin: 0; font-size: 1.15rem; color: var(--uratex-blue); }
        .table-search {
            padding: 0.55rem 0.9rem;
            border-radius: 8px;
            border: 1px solid var(--border);
            min-width: 260px;
        }
        .table-responsive {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.9rem;
        }
        th, td {
            padding: 0.85rem 1rem;
            border-bottom: 1px solid var(--border);
        }
        th {
            background: #f8fafc;
            color: var(--text-muted);
            font-weight: 600;
        }
        tr:hover { background-color: #f9fafb; }
        .badge {
            display: inline-block;
            padding: 0.25rem 0.6rem;
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: 6px;
            background: #e0e7ff;
            color: #3730a3;
        }

        @media (max-width: 992px) {
            .charts-grid, .charts-row-2 { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<header>
    <h1>Uratex Signature Analytics</h1>
    <a href="index.html" class="btn-link">← Go to Generator</a>
</header>

<div class="container">
    <!-- Stat Cards -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-title">Total Visits</div>
            <div class="kpi-value"><?= number_format($totalVisits) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-title">Unique Visitors</div>
            <div class="kpi-value"><?= number_format($uniqueIPs) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-title">Signatures Copied</div>
            <div class="kpi-value" style="color: var(--accent-green);"><?= number_format($totalCopies) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-title">Conversion Rate</div>
            <div class="kpi-value"><?= $conversionRate ?>%</div>
        </div>
    </div>

    <!-- Charts Row 1 -->
    <div class="charts-grid">
        <div class="chart-card">
            <h2>Visits & Copies (Last 14 Days)</h2>
            <canvas id="timelineChart" height="120"></canvas>
        </div>
        <div class="chart-card">
            <h2>Company Entities Breakdown</h2>
            <canvas id="companyChart" height="120"></canvas>
        </div>
    </div>

    <!-- Charts Row 2 -->
    <div class="charts-row-2">
        <div class="chart-card">
            <h2>Top Visitor Cities (IP Location)</h2>
            <canvas id="citiesChart" height="130"></canvas>
        </div>
        <div class="chart-card">
            <h2>Conversion Overview</h2>
            <canvas id="conversionPie" height="130"></canvas>
        </div>
    </div>

    <!-- Recent Copied Signatures Table -->
    <div class="table-card">
        <div class="table-header">
            <h2>Recorded Generated Signatures (<?= count($recentCopies) ?>)</h2>
            <input type="text" id="searchInput" class="table-search" placeholder="Search by name, email, or city...">
        </div>
        <div class="table-responsive">
            <table id="logTable">
                <thead>
                    <tr>
                        <th>Date & Time</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Company Entity</th>
                        <th>City</th>
                        <th>Country</th>
                        <th>IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentCopies)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 2rem;">No signature generations logged yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentCopies as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['Timestamp'] ?? '') ?></td>
                                <td><strong><?= htmlspecialchars($row['Name'] ?? '—') ?></strong></td>
                                <td><a href="mailto:<?= htmlspecialchars($row['Email'] ?? '') ?>" style="color: var(--uratex-blue); text-decoration: none;"><?= htmlspecialchars($row['Email'] ?? '—') ?></a></td>
                                <td><span class="badge"><?= htmlspecialchars($row['Company'] ?? '—') ?></span></td>
                                <td><?= htmlspecialchars($row['City'] ?? 'Unknown') ?></td>
                                <td><?= htmlspecialchars($row['Country'] ?? 'Unknown') ?></td>
                                <td style="font-family: monospace; font-size: 0.82rem; color: #555;"><?= htmlspecialchars($row['IP'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // Search Filter
    document.getElementById('searchInput').addEventListener('keyup', function() {
        const query = this.value.toLowerCase();
        const rows = document.querySelectorAll('#logTable tbody tr');
        rows.forEach(row => {
            const text = row.innerText.toLowerCase();
            row.style.display = text.includes(query) ? '' : 'none';
        });
    });

    // Chart 1: Timeline
    const timelineDates = <?= json_encode(array_keys($recentDates)) ?>;
    const timelineVisits = <?= json_encode(array_column($recentDates, 'visits')) ?>;
    const timelineCopies = <?= json_encode(array_column($recentDates, 'copies')) ?>;

    new Chart(document.getElementById('timelineChart'), {
        type: 'line',
        data: {
            labels: timelineDates,
            datasets: [
                {
                    label: 'Page Visits',
                    data: timelineVisits,
                    borderColor: '#24388d',
                    backgroundColor: 'rgba(36, 56, 141, 0.1)',
                    tension: 0.35,
                    fill: true
                },
                {
                    label: 'Copies',
                    data: timelineCopies,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.1)',
                    tension: 0.35,
                    fill: true
                }
            ]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'top' } }
        }
    });

    // Chart 2: Company Breakdown (Donut)
    const companyLabels = <?= json_encode(array_keys($companyCount)) ?>;
    const companyValues = <?= json_encode(array_values($companyCount)) ?>;

    new Chart(document.getElementById('companyChart'), {
        type: 'doughnut',
        data: {
            labels: companyLabels.length ? companyLabels : ['No data'],
            datasets: [{
                data: companyValues.length ? companyValues : [1],
                backgroundColor: [
                    '#24388d', '#10b981', '#f59e0b', '#ef4444', 
                    '#6366f1', '#ec4899', '#8b5cf6', '#14b8a6'
                ]
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });

    // Chart 3: Top Cities (Bar)
    const cityLabels = <?= json_encode(array_keys($topCities)) ?>;
    const cityValues = <?= json_encode(array_values($topCities)) ?>;

    new Chart(document.getElementById('citiesChart'), {
        type: 'bar',
        data: {
            labels: cityLabels.length ? cityLabels : ['No data'],
            datasets: [{
                label: 'Visitors',
                data: cityValues.length ? cityValues : [0],
                backgroundColor: '#3b52b3',
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            indexAxis: 'y',
            plugins: { legend: { display: false } }
        }
    });

    // Chart 4: Conversion Pie
    const totalVisitsCount = <?= $totalVisits ?>;
    const totalCopiesCount = <?= $totalCopies ?>;
    const bouncesOnly = Math.max(0, totalVisitsCount - totalCopiesCount);

    new Chart(document.getElementById('conversionPie'), {
        type: 'pie',
        data: {
            labels: ['Copied Signature', 'Viewed Only'],
            datasets: [{
                data: [totalCopiesCount, bouncesOnly],
                backgroundColor: ['#10b981', '#d1d5db']
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });
</script>
</body>
</html>
