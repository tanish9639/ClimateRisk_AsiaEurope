#!/usr/bin/env python3
"""
Logistic Regression vs Random Forest - predict whether TOMORROW is a "hot day".

Input : All_8_Locations_Weather_Data.xlsx  (hourly 2025 temperature, 8 cities)
Target: hot_tomorrow = 1 if tomorrow's daily maximum >= 30 C (absolute threshold)
        NOTE: the project's percentile-based heatwave definition (90th percentile of
        1991-2020) needs 30 years of data. With 2025 only, an absolute threshold is used.
Features (all known at the end of today): today's tmax/tmin/tmean/range, 3- and 7-day mean
        of tmax, day-to-day change, sin/cos of day of year, latitude.
Split : chronological by TARGET date - train Jan-Aug 2025, test Sep-Dec 2025.
        The test months are never used for fitting or tuning.
Baseline: Persistence ("tomorrow is hot if today was hot").

Run:   python 04_classification.py All_8_Locations_Weather_Data.xlsx
Needs: pip install pandas numpy scipy scikit-learn matplotlib openpyxl
Output folder: results_clf/
"""
import os
import sys
import warnings

import numpy as np
import pandas as pd
import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
from scipy import stats
from sklearn.calibration import calibration_curve
from sklearn.ensemble import RandomForestClassifier
from sklearn.inspection import permutation_importance
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (accuracy_score, brier_score_loss, confusion_matrix, f1_score,
                             precision_score, recall_score, roc_auc_score, roc_curve)
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

warnings.filterwarnings("ignore")
THRESH_C = 30.0
SPLIT_DATE = pd.Timestamp("2025-09-01")  # first TARGET date in the test set
FEATURES = ["tmax", "tmin", "tmean", "trange", "tmax_3d", "tmax_7d", "tmax_change",
            "sin_doy", "cos_doy", "latitude"]
SEED = 42
OUT = "results_clf"


def build(path):
    d = pd.read_excel(path)
    d["time"] = pd.to_datetime(d["time"])
    d["date"] = d["time"].dt.normalize()
    D = (d.groupby(["city", "continent", "latitude", "date"])["temperature_2m_c"]
         .agg(tmax="max", tmin="min", tmean="mean").reset_index().sort_values(["city", "date"]))
    g = D.groupby("city")
    D["trange"] = D["tmax"] - D["tmin"]
    D["tmax_3d"] = g["tmax"].transform(lambda s: s.rolling(3).mean())
    D["tmax_7d"] = g["tmax"].transform(lambda s: s.rolling(7).mean())
    D["tmax_change"] = g["tmax"].diff()
    doy = D["date"].dt.dayofyear
    D["sin_doy"], D["cos_doy"] = np.sin(2 * np.pi * doy / 365.25), np.cos(2 * np.pi * doy / 365.25)
    nxt = g["tmax"].shift(-1)
    D["target_date"] = D["date"] + pd.Timedelta(days=1)
    D["y"] = (nxt >= THRESH_C).astype(float).where(nxt.notna())
    return D.dropna(subset=FEATURES + ["y"]).reset_index(drop=True)


def clf_metrics(y, p, prob=None):
    m = dict(Accuracy=accuracy_score(y, p), Precision=precision_score(y, p, zero_division=0),
             Recall=recall_score(y, p, zero_division=0), F1=f1_score(y, p, zero_division=0))
    if prob is not None and len(np.unique(y)) == 2:
        m["ROC_AUC"] = roc_auc_score(y, prob)
        m["Brier"] = brier_score_loss(y, prob)
    return m


def block_boot(dates, n_boot=1000, block=14, seed=0):
    rng = np.random.default_rng(seed)
    ud, inv = np.unique(dates, return_inverse=True)
    order = np.argsort(inv, kind="stable")
    cnt = np.bincount(inv)
    groups = [order[s:s + c] for s, c in zip(np.r_[0, np.cumsum(cnt)[:-1]], cnt)]
    nd, nb = len(ud), int(np.ceil(len(ud) / block))
    sets = []
    for _ in range(n_boot):
        st = rng.integers(0, max(nd - block + 1, 1), nb)
        di = np.concatenate([np.arange(s, min(s + block, nd)) for s in st])[:nd]
        sets.append(np.concatenate([groups[i] for i in di]))
    return sets


def main(path):
    os.makedirs(OUT, exist_ok=True)
    D = build(path)
    tr, te = D[D.target_date < SPLIT_DATE], D[D.target_date >= SPLIT_DATE]
    Xtr, ytr, Xte, yte = tr[FEATURES], tr.y.values, te[FEATURES], te.y.values
    print(f"Samples: train {len(tr)} (hot {ytr.mean():.0%}), test {len(te)} (hot {yte.mean():.0%})")

    models = {
        "LogisticRegression": make_pipeline(StandardScaler(), LogisticRegression(max_iter=2000, random_state=SEED)),
        "RandomForest": RandomForestClassifier(n_estimators=300, min_samples_leaf=5, random_state=SEED, n_jobs=-1),
    }
    prob, pred = {"Persistence": te["tmax"].ge(THRESH_C).astype(float).values}, {}
    pred["Persistence"] = prob["Persistence"].astype(int)
    for n, m in models.items():
        m.fit(Xtr, ytr)
        prob[n] = m.predict_proba(Xte)[:, 1]
        pred[n] = (prob[n] >= 0.5).astype(int)
    names = list(prob)

    # ---- test metrics + 95% block-bootstrap CI, by continent ----
    rows, cms = [], {}
    for grp in ("All", "Europe", "Asia"):
        mk = np.ones(len(te), bool) if grp == "All" else (te.continent.values == grp)
        sets = block_boot(te.target_date.values[mk], seed=SEED)
        for n in names:
            base = clf_metrics(yte[mk], pred[n][mk], prob[n][mk] if n != "Persistence" else None)
            if grp == "All":
                cms[n] = confusion_matrix(yte, pred[n])
            bs = [clf_metrics(yte[mk][s], pred[n][mk][s], prob[n][mk][s] if n != "Persistence" else None) for s in sets]
            r = dict(region=grp, model=n, n_test=int(mk.sum()), hot_rate=yte[mk].mean())
            for k, v in base.items():
                arr = np.array([b[k] for b in bs if k in b])
                r[k] = v
                r[k + "_CI"] = f"[{np.percentile(arr, 2.5):.3f}, {np.percentile(arr, 97.5):.3f}]"
            rows.append(r)
    M = pd.DataFrame(rows)
    M.to_csv(f"{OUT}/metrics_test.csv", index=False)

    # ---- confusion matrices ----
    pd.DataFrame([dict(model=n, TN=c[0, 0], FP=c[0, 1], FN=c[1, 0], TP=c[1, 1]) for n, c in cms.items()]
                 ).to_csv(f"{OUT}/confusion_matrices.csv", index=False)
    fig, ax = plt.subplots(1, 3, figsize=(12, 3.8))
    for a, n in zip(ax, names):
        a.imshow(cms[n], cmap="Blues")
        for (i, j), v in np.ndenumerate(cms[n]):
            a.text(j, i, v, ha="center", va="center", fontsize=13)
        a.set(title=n, xlabel="Predicted", ylabel="Actual", xticks=[0, 1], yticks=[0, 1],
              xticklabels=["Not hot", "Hot"], yticklabels=["Not hot", "Hot"])
    fig.tight_layout(); fig.savefig(f"{OUT}/confusion_matrices.png", dpi=130); plt.close(fig)

    # ---- ROC ----
    fig, a = plt.subplots(figsize=(5, 4.5))
    for n in ("LogisticRegression", "RandomForest"):
        f, t, _ = roc_curve(yte, prob[n]); a.plot(f, t, label=f"{n} (AUC {roc_auc_score(yte, prob[n]):.3f})")
    a.plot([0, 1], [0, 1], "k--", lw=0.8); a.set(xlabel="False positive rate", ylabel="True positive rate", title="ROC (test)")
    a.legend(); fig.tight_layout(); fig.savefig(f"{OUT}/roc.png", dpi=130); plt.close(fig)

    # ---- calibration ----
    fig, a = plt.subplots(figsize=(5, 4.5)); cal = []
    for n in ("LogisticRegression", "RandomForest"):
        fo, mp = calibration_curve(yte, prob[n], n_bins=10, strategy="quantile")
        a.plot(mp, fo, "o-", label=n)
        cal += [dict(model=n, mean_predicted=x, observed_rate=y) for x, y in zip(mp, fo)]
    a.plot([0, 1], [0, 1], "k--", lw=0.8); a.set(xlabel="Mean predicted probability", ylabel="Observed hot-day rate", title="Calibration (test)")
    a.legend(); fig.tight_layout(); fig.savefig(f"{OUT}/calibration.png", dpi=130); plt.close(fig)
    pd.DataFrame(cal).to_csv(f"{OUT}/calibration.csv", index=False)

    # ---- cross-validation: expanding window inside the TRAINING period (validate May-Aug) ----
    cv = []
    for mth in (5, 6, 7, 8):
        a_ = tr[tr.target_date.dt.month < mth]; b_ = tr[tr.target_date.dt.month == mth]
        for n, m in models.items():
            from sklearn.base import clone
            mm = clone(m).fit(a_[FEATURES], a_.y)
            p = mm.predict_proba(b_[FEATURES])[:, 1]
            cv.append(dict(fold_month=mth, model=n, **clf_metrics(b_.y.values, (p >= 0.5).astype(int), p)))
        cv.append(dict(fold_month=mth, model="Persistence",
                       **clf_metrics(b_.y.values, b_.tmax.ge(THRESH_C).astype(int).values)))
    CV = pd.DataFrame(cv); CV.to_csv(f"{OUT}/cv_folds.csv", index=False)
    CV.groupby("model")[["Accuracy", "Precision", "Recall", "F1", "ROC_AUC", "Brier"]].agg(["mean", "std"]).round(3
        ).to_csv(f"{OUT}/cv_summary.csv")

    # ---- paired tests: LR vs RF ----
    d_ = pd.DataFrame({"date": te.target_date.values, "lr": np.abs(yte - prob["LogisticRegression"]),
                       "rf": np.abs(yte - prob["RandomForest"])}).groupby("date").mean()
    diff = d_.lr - d_.rf
    t, pt = stats.ttest_rel(d_.lr, d_.rf); w = stats.wilcoxon(diff)
    lr_ok, rf_ok = pred["LogisticRegression"] == yte, pred["RandomForest"] == yte
    b, c = int((lr_ok & ~rf_ok).sum()), int((~lr_ok & rf_ok).sum())
    mc = stats.binomtest(min(b, c), b + c, 0.5).pvalue if b + c else np.nan
    pd.DataFrame([dict(test="Paired t-test (daily mean |y - prob|)", statistic=t, p_value=pt, mean_diff_LR_minus_RF=diff.mean(), n_days=len(diff)),
                  dict(test="Wilcoxon signed-rank (same)", statistic=w.statistic, p_value=w.pvalue, mean_diff_LR_minus_RF=diff.mean(), n_days=len(diff)),
                  dict(test="McNemar exact (LR right/RF wrong vs reverse)", statistic=f"b={b}, c={c}", p_value=mc, mean_diff_LR_minus_RF=np.nan, n_days=len(te))]
                 ).to_csv(f"{OUT}/paired_tests.csv", index=False)

    # ---- feature importance ----
    lr = models["LogisticRegression"]; rf = models["RandomForest"]
    fi = pd.DataFrame({"feature": FEATURES, "LR_std_coef": lr[-1].coef_[0], "RF_impurity": rf.feature_importances_})
    for n, m in models.items():
        pi = permutation_importance(m, Xte, yte, scoring="roc_auc", n_repeats=10, random_state=SEED)
        fi[f"{n}_perm_AUC_drop"] = pi.importances_mean
    fi.sort_values("RF_impurity", ascending=False).to_csv(f"{OUT}/feature_importance.csv", index=False)
    fig, a = plt.subplots(figsize=(7, 4)); s = fi.sort_values("RF_impurity")
    a.barh(s.feature, s.RF_impurity); a.set(title="Random Forest feature importance", xlabel="Importance")
    fig.tight_layout(); fig.savefig(f"{OUT}/feature_importance.png", dpi=130); plt.close(fig)

    # ---- comparative table ----
    out = ["### Next-day hot day (>= 30 C), test = Sep-Dec 2025\n"]
    for grp in ("All", "Europe", "Asia"):
        s = M[M.region == grp]
        out.append(f"**{grp}** (n={s.n_test.iloc[0]}, hot-day rate {s.hot_rate.iloc[0]:.0%})\n")
        out.append("| Model | Accuracy | Precision | Recall | F1 | ROC-AUC | Brier |\n|---|---|---|---|---|---|---|")
        for _, r in s.iterrows():
            f = lambda k: f"{r[k]:.3f} {r[k + '_CI']}" if k in r and pd.notna(r[k]) else "-"
            out.append(f"| {r.model} | {f('Accuracy')} | {f('Precision')} | {f('Recall')} | {f('F1')} | {f('ROC_AUC')} | {f('Brier')} |")
        out.append("")
    open(f"{OUT}/comparative_table.md", "w").write("\n".join(out))
    print("\n".join(out)); print(f"\nAll outputs saved in {OUT}/")


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "All_8_Locations_Weather_Data.xlsx")