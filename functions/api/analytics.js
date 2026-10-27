export async function onRequestGet({ request, env }) {
  // Check Basic Authentication Header
  const authHeader = request.headers.get("Authorization");
  // Base64 encoding of "hradmin:HR.emgen@2026"
  const expectedAuth = "Basic " + btoa("hradmin:HR.emgen@2026");

  if (!authHeader || authHeader !== expectedAuth) {
    return new Response(JSON.stringify({ success: false, error: "Unauthorized" }), {
      status: 401,
      headers: {
        "Content-Type": "application/json",
        "WWW-Authenticate": 'Basic realm="Uratex Analytics"'
      }
    });
  }

  try {
    // 1. Overall stats
    const totalVisitsRes = await env.DB.prepare("SELECT COUNT(*) as count, COUNT(DISTINCT ip) as unique_ips FROM visits").first();
    const totalCopiesRes = await env.DB.prepare("SELECT COUNT(*) as count FROM copies").first();

    const totalVisits = totalVisitsRes?.count || 0;
    const uniqueIPs = totalVisitsRes?.unique_ips || 0;
    const totalCopies = totalCopiesRes?.count || 0;

    // 2. City breakdown (Top 7)
    const citiesRes = await env.DB.prepare(
      "SELECT city, COUNT(*) as count FROM visits WHERE city != 'Unknown City' GROUP BY city ORDER BY count DESC LIMIT 7"
    ).all();

    // 3. Company entity breakdown
    const companiesRes = await env.DB.prepare(
      "SELECT company, COUNT(*) as count FROM copies WHERE company != '' GROUP BY company ORDER BY count DESC"
    ).all();

    // 4. Office Address breakdown
    const addressesRes = await env.DB.prepare(
      "SELECT address, COUNT(*) as count FROM copies WHERE address != '' GROUP BY address ORDER BY count DESC LIMIT 10"
    ).all();

    // 5. Timeline (Last 14 days)
    const visitsTimeline = await env.DB.prepare(
      "SELECT SUBSTR(timestamp, 1, 10) as date, COUNT(*) as count FROM visits GROUP BY date ORDER BY date DESC LIMIT 14"
    ).all();

    const copiesTimeline = await env.DB.prepare(
      "SELECT SUBSTR(timestamp, 1, 10) as date, COUNT(*) as count FROM copies GROUP BY date ORDER BY date DESC LIMIT 14"
    ).all();

    // 6. Recent copies list
    const recentCopies = await env.DB.prepare(
      "SELECT timestamp, name, email, company, address, city, country, ip FROM copies ORDER BY id DESC LIMIT 200"
    ).all();

    return Response.json({
      metrics: {
        totalVisits,
        uniqueIPs,
        totalCopies,
        conversionRate: totalVisits > 0 ? ((totalCopies / totalVisits) * 100).toFixed(1) : 0
      },
      cities: citiesRes.results || [],
      companies: companiesRes.results || [],
      addresses: addressesRes.results || [],
      timeline: {
        visits: visitsTimeline.results ? visitsTimeline.results.reverse() : [],
        copies: copiesTimeline.results ? copiesTimeline.results.reverse() : []
      },
      recentCopies: recentCopies.results || []
    });
  } catch (error) {
    return Response.json({ success: false, error: error.message }, { status: 500 });
  }
}
