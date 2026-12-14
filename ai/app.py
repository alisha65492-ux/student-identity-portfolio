"""
app.py - AI microservice for the Student Identity & Portfolio System.

Run separately from the PHP application (Section 21 of the spec):

    PHP Application  -->  HTTP request  -->  Python AI Service  -->  JSON response

This service does its own thing and knows nothing about MySQL, sessions, or
HTML - it only ever receives skill lists / profile facts as JSON and returns
JSON. All persistence (saving the analysis, tying it to a student) happens on
the PHP side, in ai/skill_gap.php.

Run locally:
    pip install -r requirements.txt
    python app.py
    # Service starts on http://127.0.0.1:5000 by default
"""

import os
from flask import Flask, request, jsonify
from flask_cors import CORS

from skill_engine import analyze_skill_gap, build_recommendations

app = Flask(__name__)
CORS(app)  # allows the PHP app (different origin/port) to call this service directly if needed

PORT = int(os.environ.get("AI_SERVICE_PORT", 5000))


@app.route("/api/health", methods=["GET"])
def health():
    """Used by the PHP side to check if the AI service is reachable before relying on it."""
    return jsonify({"status": "ok"})


@app.route("/api/skill-gap", methods=["POST"])
def skill_gap():
    data = request.get_json(silent=True) or {}
    current_skills = data.get("current_skills", [])
    career_interest = data.get("career_interest", "")

    if not isinstance(current_skills, list):
        return jsonify({"error": "current_skills must be a list of strings."}), 400
    if not career_interest:
        return jsonify({"error": "career_interest is required."}), 400

    result = analyze_skill_gap(current_skills, career_interest)
    return jsonify(result)


@app.route("/api/recommendations", methods=["POST"])
def recommendations():
    data = request.get_json(silent=True) or {}
    current_skills = data.get("current_skills", [])
    career_interest = data.get("career_interest", "")

    if not isinstance(current_skills, list):
        return jsonify({"error": "current_skills must be a list of strings."}), 400
    if not career_interest:
        return jsonify({"error": "career_interest is required."}), 400

    recs = build_recommendations(current_skills, career_interest)
    return jsonify({"recommendations": recs})


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=PORT, debug=os.environ.get("AI_DEBUG", "0") == "1")
