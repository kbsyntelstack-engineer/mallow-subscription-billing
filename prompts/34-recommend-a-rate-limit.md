# Prompt 34

- Tool: Claude
- Date: 24 December 2026

---

Make the `POST /usage` rate limit configurable per merchant (defaulting to 120 req/min) rather than hardcoding a global 120 req/min cap, because merchants on high-volume plans may otherwise be throttled before they can report all of their usage. So when creating a plan based on the volume the req per min should be recommended one. 
What do you think?
