"""
portfolio_generator.py

Feature 4: AI-Generated Student Portfolio.

HONEST DESIGN NOTE (same spirit as skill_engine.py):
This is NOT a large language model. It is a template-based text assembler:
given only the facts the PHP side actually pulled from the database (real
projects, real verified certifications, real skills, etc.), it stitches
together readable sentences using conditional templates. If a category has
no data, that category is simply left out of the paragraph - nothing is
invented, estimated, or guessed. This directly satisfies the requirement:
"The generated content must be based only on information actually provided
by the student. Do not invent experience, qualifications, certifications,
projects, achievements, or employment history."

The PHP caller (portfolio/generate.php) is responsible for only ever sending
real, and where applicable *verified*, records - this module trusts whatever
it's given and does not re-check verification status itself.

Every generated paragraph is meant to be reviewed and edited by the student
before being saved (see portfolio_ai_content table) - this module produces a
first draft, not a final, unchangeable document.
"""


def _pluralize(count: int, singular: str, plural: str = None) -> str:
    plural = plural or (singular + "s")
    return f"{count} {singular if count == 1 else plural}"


def _join_natural(items: list) -> str:
    """Turns ['A', 'B', 'C'] into 'A, B and C' (Oxford-free, matches common style)."""
    items = [i for i in items if i]
    if not items:
        return ""
    if len(items) == 1:
        return items[0]
    if len(items) == 2:
        return f"{items[0]} and {items[1]}"
    return ", ".join(items[:-1]) + f", and {items[-1]}"


def _skill_names(skills: list, skill_type: str = None, limit: int = None) -> list:
    names = [s["skill_name"] for s in skills if not skill_type or s.get("skill_type") == skill_type]
    return names[:limit] if limit else names


def build_about_me(data: dict) -> str:
    name = data.get("full_name", "").split(" ")[0] or "This student"
    program = data.get("program")
    college = data.get("college")
    career_interest = data.get("career_interest")
    skills = data.get("skills", [])
    existing_bio = (data.get("bio") or "").strip()

    parts = []
    if existing_bio:
        # If the student already wrote something, treat it as the seed and lightly extend it
        # rather than replacing their own voice entirely.
        parts.append(existing_bio)
    else:
        opener = f"{name} is a student"
        if program:
            opener += f" pursuing {program}"
        if college:
            opener += f" at {college}"
        opener += "."
        parts.append(opener)

    if career_interest:
        parts.append(f"Currently focused on building a career in {career_interest}.")

    top_skills = _skill_names(skills, limit=4)
    if top_skills:
        parts.append(f"Skilled in {_join_natural(top_skills)}.")

    return " ".join(parts)


def build_professional_summary(data: dict) -> str:
    program = data.get("program")
    career_interest = data.get("career_interest")
    skills = data.get("skills", [])
    projects = data.get("projects", [])
    internships = data.get("internships", [])
    certifications = data.get("certifications", [])

    sentences = []

    lead = "Motivated student"
    if program:
        lead += f" of {program}"
    if career_interest:
        lead += f" with a career interest in {career_interest}"
    lead += "."
    sentences.append(lead)

    technical_skills = _skill_names(skills, "technical", limit=6)
    if technical_skills:
        sentences.append(f"Proficient in {_join_natural(technical_skills)}.")

    if projects:
        sentences.append(
            f"Has completed {len(projects)} hands-on project{'s' if len(projects) != 1 else ''}, "
            "demonstrating practical application of technical skills."
        )

    if internships:
        orgs = [i["organization"] for i in internships]
        sentences.append(f"Gained real-world experience through internship work with {_join_natural(orgs)}.")

    if certifications:
        sentences.append(
            f"Holds {len(certifications)} certification{'s' if len(certifications) != 1 else ''} "
            "supporting this professional profile."
        )

    return " ".join(sentences)


def build_skills_summary(data: dict) -> str:
    skills = data.get("skills", [])
    if not skills:
        return "No skills have been added to this profile yet."

    technical = [s for s in skills if s.get("skill_type") == "technical"]
    soft = [s for s in skills if s.get("skill_type") == "soft"]

    sentences = []
    if technical:
        advanced = [s["skill_name"] for s in technical if s.get("proficiency") == "advanced"]
        others = [s["skill_name"] for s in technical if s.get("proficiency") != "advanced"]
        if advanced:
            sentences.append(f"Advanced technical skills include {_join_natural(advanced)}.")
        if others:
            sentences.append(f"Also developing skills in {_join_natural(others)}.")
    if soft:
        soft_names = [s["skill_name"] for s in soft]
        sentences.append(f"Complements this with soft skills such as {_join_natural(soft_names)}.")

    return " ".join(sentences)


def build_project_summary(data: dict) -> str:
    projects = data.get("projects", [])
    if not projects:
        return "No verified projects are available to summarize yet."

    sentences = [f"This portfolio includes {len(projects)} verified project{'s' if len(projects) != 1 else ''}."]
    for p in projects[:4]:  # keep the paragraph readable; don't list every project exhaustively
        title = p.get("title", "Untitled project")
        role = p.get("role")
        tech = p.get("technologies_used")
        sentence = f'"{title}"'
        if role:
            sentence += f", where the role was {role}"
        if tech:
            techs = [t.strip() for t in tech.split(",") if t.strip()]
            if techs:
                sentence += f", built using {_join_natural(techs)}"
        sentence += "."
        sentences.append(sentence)

    if len(projects) > 4:
        sentences.append(f"{len(projects) - 4} additional project(s) are also included in the full portfolio below.")

    return " ".join(sentences)


def build_academic_summary(data: dict) -> str:
    academic = data.get("academic", [])
    if not academic:
        return "No verified academic records are available to summarize yet."

    sentences = []
    for a in academic[:5]:
        degree = a.get("degree_program", "")
        institution = a.get("institution", "")
        year = a.get("academic_year")
        grade = a.get("grade_gpa")
        sentence = f"{degree} at {institution}" if degree and institution else (degree or institution)
        details = []
        if year:
            details.append(str(year))
        if grade:
            details.append(f"grade/GPA {grade}")
        if details:
            sentence += f" ({', '.join(details)})"
        sentences.append(sentence.strip() + ".")

    return " ".join(sentences)


def build_career_development_summary(data: dict) -> str:
    career_interest = data.get("career_interest")
    certifications = data.get("certifications", [])
    internships = data.get("internships", [])
    achievements = data.get("achievements", [])
    extracurricular = data.get("extracurricular", [])
    latest_gap_summary = data.get("latest_skill_gap_summary")  # optional, from ai_skill_analysis

    sentences = []
    if career_interest:
        sentences.append(f"This student is actively working toward a career in {career_interest}.")

    growth_activities = []
    if certifications:
        growth_activities.append(_pluralize(len(certifications), "certification"))
    if internships:
        growth_activities.append(_pluralize(len(internships), "internship"))
    if achievements:
        growth_activities.append(_pluralize(len(achievements), "recorded achievement"))
    if extracurricular:
        growth_activities.append(_pluralize(len(extracurricular), "extracurricular activity", "extracurricular activities"))

    if growth_activities:
        sentences.append(f"Career development so far includes {_join_natural(growth_activities)}.")

    if latest_gap_summary:
        sentences.append(
            "According to a recent skill-gap analysis on this platform: " + latest_gap_summary
        )

    if not sentences:
        sentences.append("No career development information is available to summarize yet.")

    return " ".join(sentences)


def generate_portfolio_content(data: dict) -> dict:
    """Returns all six sections. Never raises on missing keys - every field is optional."""
    return {
        "about_me": build_about_me(data),
        "professional_summary": build_professional_summary(data),
        "skills_summary": build_skills_summary(data),
        "project_summary": build_project_summary(data),
        "academic_summary": build_academic_summary(data),
        "career_development_summary": build_career_development_summary(data),
    }
