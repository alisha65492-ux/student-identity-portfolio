"""
skill_engine.py

The actual analysis logic behind the "AI" features (Section 18-20 of the spec).

HONEST DESIGN NOTE FOR THE VIVA:
This is a rule-based / knowledge-based expert system, not a large language model.
It works by comparing a student's current skills against a hand-curated knowledge
base of skills expected for different career paths, and applying priority/reason
rules that were written by hand for each skill. This is a legitimate and classic
form of AI (expert systems), and is honestly described as such rather than
overclaiming "the AI understood your career" - the spec explicitly says not to
present recommendations as guaranteed advice, and not to claim AI usage that
isn't actually implemented. If you want to swap this for a real LLM call later,
CAREER_PATHS/SKILL_INFO below is where the domain knowledge lives; you'd replace
`analyze_skill_gap`/`build_recommendations` with a prompt built from the same
input data, while keeping this file's public function signatures unchanged.
"""

import difflib

# ---------------------------------------------------------------------------
# Knowledge base: career path -> { skill_name: priority }
# Priority reflects how central that skill is to the career path.
# ---------------------------------------------------------------------------
CAREER_PATHS = {
    "web development": {
        "html": "high", "css": "high", "javascript": "high", "php": "medium",
        "mysql": "medium", "git": "high", "rest apis": "high", "security": "medium",
        "responsive design": "medium", "node.js": "low",
    },
    "software engineering": {
        "java": "high", "python": "high", "data structures": "high", "algorithms": "high",
        "git": "high", "sql": "medium", "object oriented programming": "high",
        "testing": "medium", "system design": "low",
    },
    "data science": {
        "python": "high", "sql": "high", "statistics": "high", "pandas": "high",
        "numpy": "medium", "data visualization": "medium", "machine learning": "medium",
        "excel": "low",
    },
    "mobile app development": {
        "java": "medium", "kotlin": "high", "swift": "medium", "flutter": "high",
        "rest apis": "high", "ui/ux design": "medium", "git": "high", "firebase": "medium",
    },
    "cybersecurity": {
        "networking": "high", "linux": "high", "security": "high", "python": "medium",
        "cryptography": "medium", "ethical hacking": "medium", "risk assessment": "low",
    },
    "cloud computing": {
        "linux": "high", "networking": "medium", "aws": "high", "docker": "high",
        "kubernetes": "medium", "ci/cd": "medium", "python": "low",
    },
    "database administration": {
        "sql": "high", "mysql": "high", "database design": "high", "backup and recovery": "medium",
        "performance tuning": "medium", "security": "medium",
    },
    "ui/ux design": {
        "figma": "high", "ui/ux design": "high", "wireframing": "high", "html": "medium",
        "css": "medium", "user research": "medium", "prototyping": "medium",
    },
    "network administration": {
        "networking": "high", "linux": "high", "windows server": "medium", "security": "medium",
        "troubleshooting": "medium", "cisco": "low",
    },
    "digital marketing": {
        "seo": "high", "content writing": "high", "social media marketing": "high",
        "google analytics": "medium", "email marketing": "medium", "excel": "low",
    },
}

# Human-readable category label used to group a student's existing strengths.
SKILL_CATEGORY_LABELS = {
    "html": "Frontend basics", "css": "Frontend basics", "javascript": "Frontend basics",
    "responsive design": "Frontend basics", "php": "Backend fundamentals",
    "mysql": "Database knowledge", "sql": "Database knowledge",
    "database design": "Database knowledge", "python": "Programming fundamentals",
    "java": "Programming fundamentals", "kotlin": "Programming fundamentals",
    "swift": "Programming fundamentals", "data structures": "Computer science fundamentals",
    "algorithms": "Computer science fundamentals", "git": "Development workflow",
    "linux": "Systems knowledge", "networking": "Systems knowledge",
    "security": "Security awareness", "figma": "Design tooling",
    "ui/ux design": "Design thinking",
}

# Reason + learning-direction text shown for each recommended skill.
SKILL_INFO = {
    "html": {"reason": "The foundation of every web page's structure.", "learning_direction": "Build a few static pages by hand before using any framework."},
    "css": {"reason": "Controls layout and visual styling for the web.", "learning_direction": "Practice with Flexbox and Grid on small layout challenges."},
    "javascript": {"reason": "Adds interactivity to web pages and is required for almost all modern web work.", "learning_direction": "Learn core JS first, then a small framework like Vue or React."},
    "git": {"reason": "Useful for collaborative software development and project portfolio management.", "learning_direction": "Practice branching and pull requests on a personal GitHub repo."},
    "rest apis": {"reason": "Most modern applications communicate through REST APIs.", "learning_direction": "Build a small project that consumes a public API."},
    "security": {"reason": "Every developer needs baseline security awareness to avoid common vulnerabilities.", "learning_direction": "Study the OWASP Top 10 and apply it to a project you've built."},
    "sql": {"reason": "Almost every application stores data in a relational database.", "learning_direction": "Practice writing joins and aggregate queries against a sample database."},
    "mysql": {"reason": "One of the most widely used relational databases, and matches this project's own stack.", "learning_direction": "Practice schema design and query optimization."},
    "python": {"reason": "A versatile language used across web, data, and automation work.", "learning_direction": "Build a small script-based project, then move to a framework like Flask."},
    "data structures": {"reason": "Core computer science knowledge expected in most technical interviews.", "learning_direction": "Practice implementing lists, stacks, queues, and trees from scratch."},
    "algorithms": {"reason": "Needed to write efficient code and to pass technical interviews.", "learning_direction": "Work through sorting/searching problems on a practice platform."},
    "linux": {"reason": "Most servers and cloud environments run on Linux.", "learning_direction": "Practice basic shell commands and set up a small home server or VM."},
    "networking": {"reason": "Foundational for cybersecurity, cloud, and systems roles.", "learning_direction": "Study the OSI model and practice basic subnetting."},
    "docker": {"reason": "Standard tool for packaging and deploying applications consistently.", "learning_direction": "Containerize one of your existing projects as practice."},
    "figma": {"reason": "The industry-standard tool for UI/UX design and prototyping.", "learning_direction": "Recreate an existing app's screen to practice the tool."},
    "ui/ux design": {"reason": "Good design directly affects how usable and appealing your projects are.", "learning_direction": "Study basic usability heuristics and apply them to your own project screens."},
}

DEFAULT_INFO = {
    "reason": "Commonly expected for this career path.",
    "learning_direction": "Look for a short online course or official documentation to get started.",
}


def _normalize(text: str) -> str:
    return (text or "").strip().lower()


def _find_career_key(career_interest: str):
    key = _normalize(career_interest)
    if not key:
        return None
    if key in CAREER_PATHS:
        return key
    # Fuzzy match against known career paths, then fall back to substring match.
    matches = difflib.get_close_matches(key, CAREER_PATHS.keys(), n=1, cutoff=0.75)
    if matches:
        return matches[0]
    for known_key in CAREER_PATHS:
        if key in known_key or known_key in key:
            return known_key
    return None


def analyze_skill_gap(current_skills: list, career_interest: str) -> dict:
    """
    Returns {"matched_career": str|None, "strengths": [...], "gaps": [...], "summary": str}
    strengths: list of {"skill", "category"}
    gaps: list of {"skill", "priority"}
    """
    career_key = _find_career_key(career_interest)
    current_norm = {_normalize(s) for s in current_skills}

    if not career_key:
        return {
            "matched_career": None,
            "strengths": [],
            "gaps": [],
            "summary": (
                f"We don't yet have a skill map for \"{career_interest}\". "
                "Try a broader career interest (e.g. \"Web Development\", \"Data Science\", "
                "\"Cybersecurity\") in your profile for a more useful analysis."
            ),
        }

    required = CAREER_PATHS[career_key]
    strengths = []
    gaps = []

    for skill, priority in required.items():
        if skill in current_norm:
            category = SKILL_CATEGORY_LABELS.get(skill, "Relevant skill")
            strengths.append({"skill": skill.title(), "category": category})
        else:
            gaps.append({"skill": skill.title(), "priority": priority})

    # Sort gaps by priority so the most important ones are listed first.
    priority_rank = {"high": 0, "medium": 1, "low": 2}
    gaps.sort(key=lambda g: priority_rank.get(g["priority"], 3))

    if not gaps:
        summary = (
            f"Your current skills already cover every core skill we track for "
            f"{career_key.title()}. Consider deepening these skills with real projects, "
            "or exploring a related specialization."
        )
    else:
        top_gap_names = ", ".join(g["skill"] for g in gaps[:3])
        summary = (
            f"Based on your skills and interest in {career_key.title()}, you have a solid "
            f"foundation in {len(strengths)} relevant area(s). The most impactful next skills "
            f"to learn appear to be: {top_gap_names}. This analysis is a general guide, not a "
            "guaranteed career outcome — consider it a starting point for your own research."
        )

    return {"matched_career": career_key.title(), "strengths": strengths, "gaps": gaps, "summary": summary}


def build_recommendations(current_skills: list, career_interest: str, max_items: int = 6) -> list:
    """
    Returns a prioritized list of:
      {"skill_name", "priority", "reason", "learning_direction"}
    Derived directly from the gap analysis so the two features stay consistent.
    """
    analysis = analyze_skill_gap(current_skills, career_interest)
    recommendations = []
    for gap in analysis["gaps"][:max_items]:
        skill_key = _normalize(gap["skill"])
        info = SKILL_INFO.get(skill_key, DEFAULT_INFO)
        recommendations.append({
            "skill_name": gap["skill"],
            "priority": gap["priority"],
            "reason": info["reason"],
            "learning_direction": info["learning_direction"],
        })
    return recommendations
