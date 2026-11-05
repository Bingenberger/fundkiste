import importlib
from pathlib import Path
import sys

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import pytest


@pytest.fixture
def env(tmp_path, monkeypatch):
    monkeypatch.setenv("FUNDKISTE_DATA", str(tmp_path))
    monkeypatch.setenv("FUNDKISTE_BASE_URL", "https://fundkiste.schule.example")
    monkeypatch.delenv("FUNDKISTE_TEAM_KEY", raising=False)
    monkeypatch.delenv("FUNDKISTE_TEAM_KEY_FILE", raising=False)
    for name in ("app", "fk_migrate", "fk_setup"):
        sys.modules.pop(name, None)
    return tmp_path


def load(name):
    return importlib.import_module(name)
