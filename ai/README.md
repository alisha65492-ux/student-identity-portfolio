# AI Microservice

A small Flask service providing the three AI features from the spec:

1. **Skill-gap analysis** (`POST /api/skill-gap`)
2. **Skill recommendations** (`POST /api/recommendations`)
3. Portfolio improvement suggestions are handled **entirely in PHP** (`ai/portfolio_suggestions.php`
   on the main app) since they're just completeness checks over the student's own database
   records — no external service needed, and it means that feature keeps working even if this
   Python service is completely down.

## What kind of "AI" is this, honestly?

This is a **rule-based / knowledge-based expert system**, not a large language model. It compares
a student's current skills against a hand-written knowledge base mapping career paths to expected
skills (`skill_engine.py`), and returns prioritized gaps with pre-written explanations.

This is a legitimate, classic AI technique (expert systems), and it's described honestly as such
here rather than overstating it as "the AI understood your career" — matching the spec's
requirement not to claim AI capability that isn't actually implemented, and not to present
recommendations as guaranteed advice.

If you want to swap this for a real LLM call later, `skill_engine.py` is the only file you'd need
to touch — keep `analyze_skill_gap()` and `build_recommendations()`'s function signatures the
same, and swap their internals for a prompt + API call. `app.py` and the PHP integration
(`includes/ai_client.php`) wouldn't need to change at all.

## Running it

```bash
cd ai
pip install -r requirements.txt
python app.py
```

The service starts on `http://127.0.0.1:5000` by default (matches `AI_SERVICE_URL` in
`config/config.php`). Leave this running in its own terminal alongside XAMPP.

## Testing it directly (without the PHP app)

```bash
curl -X POST http://127.0.0.1:5000/api/skill-gap \
  -H "Content-Type: application/json" \
  -d '{"current_skills": ["HTML", "CSS", "PHP", "MySQL"], "career_interest": "Web Development"}'
```

## Graceful fallback

The PHP side (`includes/ai_client.php`) uses a short timeout (`AI_SERVICE_TIMEOUT` in
`config/config.php`, default 4 seconds) and never throws on failure — if this service isn't
running, `ai/skill_gap.php` shows a friendly "AI service temporarily unavailable" message and
still displays the most recent analysis saved in the database, instead of breaking the page.
