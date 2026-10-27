
export async function onRequestPost({ request, env }) {
  try {
    const payload = await request.json();
    const event = payload.event || "visit";

    // Cloudflare natively provides client IP and geo-location
    const ip = request.headers.get("CF-Connecting-IP") || "127.0.0.1";
    const city = request.cf?.city || "Unknown City";
    const country = request.cf?.country || "Unknown Country";
    const userAgent = request.headers.get("User-Agent") || "Unknown";
    const timestamp = new Date().toISOString().replace("T", " ").substring(0, 19);

    if (event === "copy") {
      await env.DB.prepare(
        `INSERT INTO copies (timestamp, name, email, company, city, country, ip) 
         VALUES (?, ?, ?, ?, ?, ?, ?)`
      )
        .bind(
          timestamp,
          payload.name || "",
          payload.email || "",
          payload.company || "",
          city,
          country,
          ip
        )
        .run();

      return Response.json({ success: true, logged: "copy" });
    }

    // Default: visit event
    await env.DB.prepare(
      `INSERT INTO visits (timestamp, ip, city, country, user_agent) 
       VALUES (?, ?, ?, ?, ?)`
    )
      .bind(timestamp, ip, city, country, userAgent)
      .run();

    return Response.json({ success: true, logged: "visit" });
  } catch (error) {
    return Response.json({ success: false, error: error.message }, { status: 500 });
  }
}
