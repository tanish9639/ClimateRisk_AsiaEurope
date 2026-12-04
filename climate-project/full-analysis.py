#!/usr/bin/env python3
"""
FULL PROJECT - Europe vs Asia climate: ONE script, ALL results.
 
Input : All_8_Locations_Weather_Data.xlsx  (hourly 2025 temperature, 8 cities)
 
PART A  CLASSIFICATION  Logistic Regression vs Random Forest
        Question: will TOMORROW be a hot day (daily max >= 30 C)?
        Metrics : Accuracy, Precision, Recall, F1, Confusion matrix, ROC-AUC, Brier,
                  95% CI, cross-validation, paired tests (t-test, Wilcoxon, McNemar),
                  calibration, feature importance
PART B  REGRESSION      Linear Regression vs Random Forest
        Question: what will TOMORROW'S MAXIMUM TEMPERATURE be?
        Metrics : R2, MAE, RMSE, 95% CI, cross-validation, paired t-test + Wilcoxon,
                  residual analysis, predicted-vs-actual, feature importance
 
Both parts use the SAME samples, features and split:
  features : today's tmax/tmin/tmean/range, 3-day and 7-day mean tmax, day-to-day change,
             sin/cos of day-of-year, latitude
  split    : chronological by TARGET date - train Jan-Aug 2025, test Sep-Dec 2025
  baseline : Persistence (tomorrow = today)
 
HOW TO RUN (VS Code terminal, in the folder containing this file and the Excel file):
    python -m pip install pandas numpy scipy scikit-learn matplotlib openpyxl
    python full_project.py All_8_Locations_Weather_Data.xlsx
 
Everything is saved in the folder  results_all/
    FINAL_SUMMARY.md          <- both result tables in one place (start here)
    classification/ ...       <- Part A tables and plots
    regression/ ...           <- Part B tables and plots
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
from sklearn.base import clone
from sklearn.calibration import calibration_curve
from sklearn.ensemble import RandomForestClassifier, RandomForestRegressor
from sklearn.inspection import permutation_importance
from sklearn.linear_model import LinearRegression, LogisticRegression
from sklearn.metrics import (accuracy_score, brier_score_loss, confusion_matrix, f1_score,
                             mean_absolute_error, mean_squared_error, precision_score,
                             r2_score, recall_score, roc_auc_score, roc_curve)
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler
 
warnings.filterwarnings("ignore")
 
THRESH_C = 30.0                          # hot-day threshold (degrees C)
SPLIT_DATE = pd.Timestamp("2025-09-01")  # first TARGET date in the test set
FEATURES = ["tmax", "tmin", "tmean", "trange", "tmax_3d", "tmax_7d", "tmax_change",
            "sin_doy", "cos_doy", "latitude"]
SEED = 42
OUT = "results_all"
 
 
# =============================================================================
# SHARED: data preparation and helpers
# =============================================================================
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
    D["target_date"] = D["date"] + pd.Timedelta(days=1)
    D["y_temp"] = g["tmax"].shift(-1)                       # regression target
    D["y_hot"] = (D["y_temp"] >= THRESH_C).astype(float)    # classification target
    D = D.dropna(subset=FEATURES + ["y_temp"]).reset_index(drop=True)
    return D
 
 
def block_boot(dates, n_boot=1000, block=14, seed=0):
    """Moving-block bootstrap over calendar days (keeps autocorrelation)."""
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
 
 
def clf_metrics(y, p, prob=None):
    m = dict(Accuracy=accuracy_score(y, p), Precision=precision_score(y, p, zero_division=0),
             Recall=recall_score(y, p, zero_division=0), F1=f1_score(y, p, zero_division=0))
    if prob is not None and len(np.unique(y)) == 2:
        m["ROC_AUC"] = roc_auc_score(y, prob)
        m["Brier"] = brier_score_loss(y, prob)
    return m
 
 
def reg_metrics(y, p):
    return dict(R2=r2_score(y, p), MAE=mean_absolute_error(y, p), RMSE=np.sqrt(mean_squared_error(y, p)))
 
 
# =============================================================================
# PART A - CLASSIFICATION
# =============================================================================
def run_classification(D, out):
    os.makedirs(out, exist_ok=True)
    tr, te = D[D.target_date < SPLIT_DATE], D[D.target_date >= SPLIT_DATE]
    Xtr, ytr, Xte, yte = tr[FEATURES], tr.y_hot.values, te[FEATURES], te.y_hot.values
    print(f"[A] Classification samples: train {len(tr)} (hot {ytr.mean():.0%}), test {len(te)} (hot {yte.mean():.0%})")
 
    models = {
        "LogisticRegression": make_pipeline(StandardScaler(), LogisticRegression(max_iter=2000, random_state=SEED)),
        "RandomForest": RandomForestClassifier(n_estimators=300, min_samples_leaf=5, random_state=SEED, n_jobs=-1),
    }
    prob = {"Persistence": te["tmax"].ge(THRESH_C).astype(float).values}
    pred = {"Persistence": prob["Persistence"].astype(int)}
    for n, m in models.items():
        m.fit(Xtr, ytr)
        prob[n] = m.predict_proba(Xte)[:, 1]
        pred[n] = (prob[n] >= 0.5).astype(int)
    names = list(prob)
 
    # test metrics + 95% CI by continent
    rows, cms = [], {}
    for grp in ("All", "Europe", "Asia"):
        mk = np.ones(len(te), bool) if grp == "All" else (te.continent.values == grp)
        sets = block_boot(te.target_date.values[mk], seed=SEED)
        for n in names:
            use_p = n != "Persistence"
            base = clf_metrics(yte[mk], pred[n][mk], prob[n][mk] if use_p else None)
            if grp == "All":
                cms[n] = confusion_matrix(yte, pred[n])
            bs = [clf_metrics(yte[mk][s], pred[n][mk][s], prob[n][mk][s] if use_p else None) for s in sets]
            r = dict(region=grp, model=n, n_test=int(mk.sum()), hot_rate=yte[mk].mean())
            for k, v in base.items():
                arr = np.array([b[k] for b in bs if k in b])
                r[k] = v
                r[k + "_CI"] = f"[{np.percentile(arr, 2.5):.3f}, {np.percentile(arr, 97.5):.3f}]"
            rows.append(r)
    M = pd.DataFrame(rows)
    M.to_csv(f"{out}/metrics_test.csv", index=False)
 
    # confusion matrices
    pd.DataFrame([dict(model=n, TN=c[0, 0], FP=c[0, 1], FN=c[1, 0], TP=c[1, 1]) for n, c in cms.items()]
                 ).to_csv(f"{out}/confusion_matrices.csv", index=False)
    fig, ax = plt.subplots(1, 3, figsize=(12, 3.8))
    for a, n in zip(ax, names):
        a.imshow(cms[n], cmap="Blues")
        for (i, j), v in np.ndenumerate(cms[n]):
            a.text(j, i, v, ha="center", va="center", fontsize=13)
        a.set(title=n, xlabel="Predicted", ylabel="Actual", xticks=[0, 1], yticks=[0, 1],
              xticklabels=["Not hot", "Hot"], yticklabels=["Not hot", "Hot"])
    fig.tight_layout(); fig.savefig(f"{out}/confusion_matrices.png", dpi=130); plt.close(fig)
 
    # ROC
    fig, a = plt.subplots(figsize=(5, 4.5))
    for n in models:
        f, t, _ = roc_curve(yte, prob[n]); a.plot(f, t, label=f"{n} (AUC {roc_auc_score(yte, prob[n]):.3f})")
    a.plot([0, 1], [0, 1], "k--", lw=0.8); a.set(xlabel="False positive rate", ylabel="True positive rate", title="ROC (test)")
    a.legend(); fig.tight_layout(); fig.savefig(f"{out}/roc.png", dpi=130); plt.close(fig)
 
    # calibration
    fig, a = plt.subplots(figsize=(5, 4.5)); cal = []
    for n in models:
        fo, mp = calibration_curve(yte, prob[n], n_bins=10, strategy="quantile")
        a.plot(mp, fo, "o-", label=n)
        cal += [dict(model=n, mean_predicted=x, observed_rate=y) for x, y in zip(mp, fo)]
    a.plot([0, 1], [0, 1], "k--", lw=0.8); a.set(xlabel="Mean predicted probability", ylabel="Observed hot-day rate", title="Calibration (test)")
    a.legend(); fig.tight_layout(); fig.savefig(f"{out}/calibration.png", dpi=130); plt.close(fig)
    pd.DataFrame(cal).to_csv(f"{out}/calibration.csv", index=False)
 
    # cross-validation (expanding window inside training period, validate May-Aug)
    cv = []
    for mth in (5, 6, 7, 8):
        a_, b_ = tr[tr.target_date.dt.month < mth], tr[tr.target_date.dt.month == mth]
        for n, m in models.items():
            mm = clone(m).fit(a_[FEATURES], a_.y_hot)
            p = mm.predict_proba(b_[FEATURES])[:, 1]
            cv.append(dict(fold_month=mth, model=n, **clf_metrics(b_.y_hot.values, (p >= 0.5).astype(int), p)))
        cv.append(dict(fold_month=mth, model="Persistence",
                       **clf_metrics(b_.y_hot.values, b_.tmax.ge(THRESH_C).astype(int).values)))
    CV = pd.DataFrame(cv); CV.to_csv(f"{out}/cv_folds.csv", index=False)
    CV.groupby("model")[["Accuracy", "Precision", "Recall", "F1", "ROC_AUC", "Brier"]].agg(["mean", "std"]).round(3
        ).to_csv(f"{out}/cv_summary.csv")
 
    # paired tests LR vs RF
    d_ = pd.DataFrame({"date": te.target_date.values, "lr": np.abs(yte - prob["LogisticRegression"]),
                       "rf": np.abs(yte - prob["RandomForest"])}).groupby("date").mean()
    diff = d_.lr - d_.rf
    t, pt = stats.ttest_rel(d_.lr, d_.rf); w = stats.wilcoxon(diff)
    lr_ok, rf_ok = pred["LogisticRegression"] == yte, pred["RandomForest"] == yte
    b, c = int((lr_ok & ~rf_ok).sum()), int((~lr_ok & rf_ok).sum())
    mc = stats.binomtest(min(b, c), b + c, 0.5).pvalue if b + c else np.nan
    pd.DataFrame([
        dict(test="Paired t-test (daily mean |y - prob|)", statistic=t, p_value=pt, mean_diff_LR_minus_RF=diff.mean(), n_days=len(diff)),
        dict(test="Wilcoxon signed-rank (same)", statistic=w.statistic, p_value=w.pvalue, mean_diff_LR_minus_RF=diff.mean(), n_days=len(diff)),
        dict(test="McNemar exact (LR right/RF wrong vs reverse)", statistic=f"b={b}, c={c}", p_value=mc, mean_diff_LR_minus_RF=np.nan, n_days=len(te)),
    ]).to_csv(f"{out}/paired_tests.csv", index=False)
 
    # feature importance
    lr, rf = models["LogisticRegression"], models["RandomForest"]
    fi = pd.DataFrame({"feature": FEATURES, "LR_std_coef": lr[-1].coef_[0], "RF_impurity": rf.feature_importances_})
    for n, m in models.items():
        pi = permutation_importance(m, Xte, yte, scoring="roc_auc", n_repeats=10, random_state=SEED)
        fi[f"{n}_perm_AUC_drop"] = pi.importances_mean
    fi = fi.sort_values("RF_impurity", ascending=False)
    fi.to_csv(f"{out}/feature_importance.csv", index=False)
    fig, a = plt.subplots(figsize=(7, 4)); s = fi.sort_values("RF_impurity")
    a.barh(s.feature, s.RF_impurity); a.set(title="Random Forest feature importance (hot-day)", xlabel="Importance")
    fig.tight_layout(); fig.savefig(f"{out}/feature_importance.png", dpi=130); plt.close(fig)
 
    # comparative table
    txt = ["### PART A - Next-day HOT DAY (>= 30 C), test = Sep-Dec 2025\n"]
    for grp in ("All", "Europe", "Asia"):
        s = M[M.region == grp]
        txt.append(f"**{grp}** (n={s.n_test.iloc[0]}, hot-day rate {s.hot_rate.iloc[0]:.0%})\n")
        txt.append("| Model | Accuracy | Precision | Recall | F1 | ROC-AUC | Brier |\n|---|---|---|---|---|---|---|")
        for _, r in s.iterrows():
            f = lambda k: f"{r[k]:.3f} {r[k + '_CI']}" if k in r and pd.notna(r[k]) else "-"
            txt.append(f"| {r.model} | {f('Accuracy')} | {f('Precision')} | {f('Recall')} | {f('F1')} | {f('ROC_AUC')} | {f('Brier')} |")
        txt.append("")
    cm = pd.read_csv(f"{out}/confusion_matrices.csv")
    txt.append("**Confusion matrices (all test days)**\n")
    txt.append("| Model | TN | FP | FN | TP |\n|---|---|---|---|---|")
    for _, r in cm.iterrows():
        txt.append(f"| {r.model} | {r.TN} | {r.FP} | {r.FN} | {r.TP} |")
    txt.append("")
    txt.append("**Cross-validation (mean of May-Aug folds)**\n")
    txt.append(CV.groupby("model")[["Accuracy", "Precision", "Recall", "F1", "ROC_AUC"]].mean().round(3).reset_index().to_markdown(index=False)
               if hasattr(pd.DataFrame, "to_markdown") and _has_tabulate() else
               CV.groupby("model")[["Accuracy", "Precision", "Recall", "F1", "ROC_AUC"]].mean().round(3).to_string())
    txt.append("")
    pt_df = pd.read_csv(f"{out}/paired_tests.csv")
    txt.append("**Paired tests, Logistic Regression vs Random Forest**\n")
    txt.append(pt_df[["test", "p_value"]].round(4).to_string(index=False))
    txt.append("")
    open(f"{out}/comparative_table.md", "w").write("\n".join(txt))
    return "\n".join(txt)
 
 
def _has_tabulate():
    try:
        import tabulate  # noqa: F401
        return True
    except ImportError:
        return False
 
 
# =============================================================================
# PART B - REGRESSION
# =============================================================================
def run_regression(D, out):
    os.makedirs(out, exist_ok=True)
    tr, te = D[D.target_date < SPLIT_DATE], D[D.target_date >= SPLIT_DATE]
    Xtr, ytr, Xte, yte = tr[FEATURES], tr.y_temp.values, te[FEATURES], te.y_temp.values
    print(f"[B] Regression samples: train {len(tr)}, test {len(te)}")
 
    models = {"LinearRegression": LinearRegression(),
              "RandomForest": RandomForestRegressor(n_estimators=300, min_samples_leaf=5,
                                                    random_state=SEED, n_jobs=-1)}
    pred = {"Persistence": te["tmax"].values}
    for n, m in models.items():
        pred[n] = m.fit(Xtr, ytr).predict(Xte)
    names = list(pred)
 
    # test metrics + 95% CI by continent
    rows = []
    for grp in ("All", "Europe", "Asia"):
        mk = np.ones(len(te), bool) if grp == "All" else (te.continent.values == grp)
        sets = block_boot(te.target_date.values[mk], seed=SEED)
        for n in names:
            base = reg_metrics(yte[mk], pred[n][mk])
            bs = [reg_metrics(yte[mk][s], pred[n][mk][s]) for s in sets]
            r = dict(region=grp, model=n, n_test=int(mk.sum()))
            for k, v in base.items():
                arr = np.array([b[k] for b in bs])
                r[k], r[k + "_CI"] = v, f"[{np.percentile(arr, 2.5):.3f}, {np.percentile(arr, 97.5):.3f}]"
            rows.append(r)
    M = pd.DataFrame(rows)
    M.to_csv(f"{out}/metrics_test.csv", index=False)
 
    # cross-validation
    cv = []
    for mth in (5, 6, 7, 8):
        a_, b_ = tr[tr.target_date.dt.month < mth], tr[tr.target_date.dt.month == mth]
        cv.append(dict(fold_month=mth, model="Persistence", **reg_metrics(b_.y_temp.values, b_.tmax.values)))
        for n, m in models.items():
            cv.append(dict(fold_month=mth, model=n,
                           **reg_metrics(b_.y_temp.values, clone(m).fit(a_[FEATURES], a_.y_temp).predict(b_[FEATURES]))))
    CV = pd.DataFrame(cv)
    CV.to_csv(f"{out}/cv_folds.csv", index=False)
    CV.groupby("model")[["R2", "MAE", "RMSE"]].agg(["mean", "std"]).round(3).to_csv(f"{out}/cv_summary.csv")
 
    # paired tests on daily mean absolute error
    ae = pd.DataFrame({n: np.abs(yte - pred[n]) for n in names})
    ae["date"] = te.target_date.values
    daily = ae.groupby("date").mean()
    tests = []
    for i, m1 in enumerate(names):
        for m2 in names[i + 1:]:
            diff = daily[m1] - daily[m2]
            t, pt = stats.ttest_rel(daily[m1], daily[m2])
            try:
                pw = stats.wilcoxon(diff).pvalue
            except ValueError:
                pw = np.nan
            tests.append(dict(model_1=m1, model_2=m2, n_days=len(diff), mean_abs_err_diff_C=diff.mean(),
                              cohens_dz=diff.mean() / diff.std(ddof=1), t_stat=t, p_ttest=pt, p_wilcoxon=pw))
    T = pd.DataFrame(tests)
    T.to_csv(f"{out}/paired_tests.csv", index=False)
 
    # residual analysis
    rs, rng = [], np.random.default_rng(SEED)
    fig, ax = plt.subplots(3, 3, figsize=(13, 11))
    for r_, n in enumerate(["Persistence", "LinearRegression", "RandomForest"]):
        res = yte - pred[n]
        tmp = pd.DataFrame(dict(city=te.city.values, date=te.target_date.values, res=res)).sort_values(["city", "date"])
        nxt = tmp.groupby("city")["res"].shift(-1)
        r1 = np.corrcoef(tmp.res[nxt.notna()], nxt[nxt.notna()])[0, 1]
        sub = rng.choice(len(res), min(5000, len(res)), replace=False)
        rs.append(dict(model=n, mean_resid=res.mean(), sd_resid=res.std(), skew=stats.skew(res),
                       excess_kurtosis=stats.kurtosis(res), shapiro_p=stats.shapiro(res[sub])[1],
                       lag1_autocorr=r1, durbin_watson=2 * (1 - r1),
                       mean_resid_Europe=res[te.continent.values == "Europe"].mean(),
                       mean_resid_Asia=res[te.continent.values == "Asia"].mean(),
                       min_resid=res.min(), max_resid=res.max()))
        ax[r_, 0].scatter(pred[n], res, s=5, alpha=0.4); ax[r_, 0].axhline(0, color="k", lw=0.8)
        ax[r_, 0].set(title=f"{n}: residual vs predicted", xlabel="Predicted tmax (C)", ylabel="Residual (C)")
        ax[r_, 1].hist(res, bins=40); ax[r_, 1].set(title=f"{n}: residual histogram", xlabel="Residual (C)")
        stats.probplot(res, dist="norm", plot=ax[r_, 2]); ax[r_, 2].set_title(f"{n}: normal Q-Q")
    fig.tight_layout(); fig.savefig(f"{out}/residual_analysis.png", dpi=130); plt.close(fig)
    R = pd.DataFrame(rs); R.to_csv(f"{out}/residual_stats.csv", index=False)
 
    # predicted vs actual
    fig, ax = plt.subplots(1, 2, figsize=(10, 4.5))
    for a, n in zip(ax, ["LinearRegression", "RandomForest"]):
        a.scatter(yte, pred[n], s=5, alpha=0.4)
        lim = [min(yte.min(), pred[n].min()), max(yte.max(), pred[n].max())]
        a.plot(lim, lim, "k--", lw=0.8); a.set(title=f"{n}: predicted vs actual", xlabel="Actual tmax (C)", ylabel="Predicted tmax (C)")
    fig.tight_layout(); fig.savefig(f"{out}/predicted_vs_actual.png", dpi=130); plt.close(fig)
 
    # feature importance
    fi = pd.DataFrame({"feature": FEATURES, "RF_impurity": models["RandomForest"].feature_importances_,
                       "LR_coef": models["LinearRegression"].coef_})
    for n, m in models.items():
        pi = permutation_importance(m, Xte, yte, scoring="neg_root_mean_squared_error", n_repeats=10, random_state=SEED)
        fi[f"{n}_perm_RMSE_increase"] = pi.importances_mean
    fi.sort_values("RF_impurity", ascending=False).to_csv(f"{out}/feature_importance.csv", index=False)
 
    # comparative table
    txt = ["### PART B - Next-day MAXIMUM TEMPERATURE, test = Sep-Dec 2025\n"]
    for grp in ("All", "Europe", "Asia"):
        s = M[M.region == grp]
        txt.append(f"**{grp}** (n={s.n_test.iloc[0]})\n")
        txt.append("| Model | R2 | MAE (C) | RMSE (C) |\n|---|---|---|---|")
        for _, r in s.iterrows():
            txt.append(f"| {r.model} | {r.R2:.3f} {r.R2_CI} | {r.MAE:.3f} {r.MAE_CI} | {r.RMSE:.3f} {r.RMSE_CI} |")
        txt.append("")
    txt.append("**Cross-validation (mean of May-Aug folds)**\n")
    txt.append(CV.groupby("model")[["R2", "MAE", "RMSE"]].mean().round(3).to_string())
    txt.append("")
    txt.append("**Paired tests on daily absolute error (p-values)**\n")
    txt.append(T[["model_1", "model_2", "mean_abs_err_diff_C", "p_ttest", "p_wilcoxon"]].round(4).to_string(index=False))
    txt.append("")
    txt.append("**Residual analysis (test period)**\n")
    txt.append(R[["model", "mean_resid", "sd_resid", "skew", "excess_kurtosis", "lag1_autocorr", "durbin_watson"]].round(3).to_string(index=False))
    txt.append("")
    open(f"{out}/comparative_table.md", "w").write("\n".join(txt))
    return "\n".join(txt)
 
 
# =============================================================================
# MAIN
# =============================================================================
def main(path):
    os.makedirs(OUT, exist_ok=True)
    D = build(path)
    print(f"Loaded {D.city.nunique()} cities, {len(D)} daily samples "
          f"({D.date.min().date()} to {D.date.max().date()} features)")
    a = run_classification(D, f"{OUT}/classification")
    b = run_regression(D, f"{OUT}/regression")
    notes = """
### Notes for the report
- Data: Open-Meteo hourly 2025 temperature for 8 grid points (4 Europe, 4 Asia), converted to daily values. No values were filled in.
- Split: train Jan-Aug 2025, test Sep-Dec 2025 (chronological). Test months were never used for fitting.
- Hot day = daily max >= 30 C (absolute threshold). The percentile-based heatwave definition needs a 1991-2020 baseline, which this dataset does not have.
- Persistence ("tomorrow = today") is the baseline every model must beat.
- 95% CIs use a moving-block bootstrap (14-day blocks). Daily data are autocorrelated, so p-values from paired tests are approximate.
- Europe has few hot days in the test period, so Europe classification scores have wide intervals.
- This is a pilot study on one year of data, not a long-term climate analysis.
"""
    summary = "# FINAL SUMMARY - Europe vs Asia next-day temperature study\n\n" + a + "\n\n" + b + "\n" + notes
    open(f"{OUT}/FINAL_SUMMARY.md", "w", encoding="utf-8").write(summary)
    print("\n" + summary)
    print(f"\nDONE. Everything is saved in the '{OUT}' folder. Open FINAL_SUMMARY.md first.")
 
 
if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "All_8_Locations_Weather_Data.xlsx")
 