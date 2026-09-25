import pytest

from sinora_ai.api.auth import decode_token
from sinora_ai.devtoken import main
from tests.conftest import MEETING, SECRET


def test_token_dev_lolos_verifikasi(
    monkeypatch: pytest.MonkeyPatch, capsys: pytest.CaptureFixture[str]
) -> None:
    monkeypatch.setenv("AI_SHARED_SECRET", SECRET)
    assert main(["playback", MEETING]) == 0
    claims = decode_token(capsys.readouterr().out.strip(), SECRET)
    assert (claims.scope, claims.sub) == ("playback", MEETING)


def test_token_dev_menolak_ttl_panjang(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("AI_SHARED_SECRET", SECRET)
    assert main(["upload", MEETING, "--ttl", "901"]) == 2


def test_token_dev_butuh_secret(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("AI_SHARED_SECRET", raising=False)
    assert main(["upload", MEETING]) == 2
