# FINAL SUMMARY - Europe vs Asia next-day temperature study

### PART A - Next-day HOT DAY (>= 30 C), test = Sep-Dec 2025

**All** (n=976, hot-day rate 16%)

| Model | Accuracy | Precision | Recall | F1 | ROC-AUC | Brier |
|---|---|---|---|---|---|---|
| Persistence | 0.964 [0.941, 0.991] | 0.877 [0.809, 0.944] | 0.895 [0.862, 0.955] | 0.886 [0.843, 0.947] | - | - |
| LogisticRegression | 0.955 [0.924, 0.987] | 0.851 [0.677, 0.947] | 0.862 [0.814, 0.944] | 0.856 [0.753, 0.942] | 0.989 [0.981, 0.998] | 0.031 [0.012, 0.048] |
| RandomForest | 0.959 [0.931, 0.987] | 0.850 [0.696, 0.939] | 0.895 [0.833, 0.956] | 0.872 [0.767, 0.944] | 0.991 [0.982, 0.998] | 0.030 [0.012, 0.047] |

**Europe** (n=488, hot-day rate 3%)

| Model | Accuracy | Precision | Recall | F1 | ROC-AUC | Brier |
|---|---|---|---|---|---|---|
| Persistence | 0.984 [0.965, 1.000] | 0.692 [0.000, 0.834] | 0.692 [0.000, 0.875] | 0.692 [0.000, 0.824] | - | - |
| LogisticRegression | 0.980 [0.955, 1.000] | 0.800 [0.000, 1.000] | 0.308 [0.000, 0.500] | 0.444 [0.000, 0.667] | 0.991 [0.983, 0.998] | 0.013 [0.003, 0.028] |
| RandomForest | 0.984 [0.963, 1.000] | 0.778 [0.000, 1.000] | 0.538 [0.000, 0.667] | 0.636 [0.000, 0.800] | 0.986 [0.971, 0.998] | 0.015 [0.005, 0.032] |

**Asia** (n=488, hot-day rate 28%)

| Model | Accuracy | Precision | Recall | F1 | ROC-AUC | Brier |
|---|---|---|---|---|---|---|
| Persistence | 0.945 [0.910, 0.984] | 0.894 [0.824, 0.952] | 0.914 [0.878, 0.962] | 0.904 [0.853, 0.954] | - | - |
| LogisticRegression | 0.930 [0.885, 0.980] | 0.852 [0.677, 0.947] | 0.914 [0.849, 0.960] | 0.882 [0.756, 0.948] | 0.984 [0.968, 0.996] | 0.049 [0.022, 0.072] |
| RandomForest | 0.934 [0.891, 0.977] | 0.854 [0.693, 0.942] | 0.928 [0.855, 0.962] | 0.890 [0.770, 0.948] | 0.986 [0.972, 0.997] | 0.046 [0.021, 0.068] |

**Confusion matrices (all test days)**

| Model | TN | FP | FN | TP |
|---|---|---|---|---|
| Persistence | 805 | 19 | 16 | 136 |
| LogisticRegression | 801 | 23 | 21 | 131 |
| RandomForest | 800 | 24 | 16 | 136 |

**Cross-validation (mean of May-Aug folds)**

                    Accuracy  Precision  Recall     F1  ROC_AUC
model                                                          
LogisticRegression     0.884      0.917   0.876  0.894    0.945
Persistence            0.879      0.893   0.889  0.891      NaN
RandomForest           0.888      0.888   0.924  0.905    0.945

**Paired tests, Logistic Regression vs Random Forest**

                                        test  p_value
       Paired t-test (daily mean |y - prob|)   0.0000
                 Wilcoxon signed-rank (same)   0.0000
McNemar exact (LR right/RF wrong vs reverse)   0.4807


### PART B - Next-day MAXIMUM TEMPERATURE, test = Sep-Dec 2025

**All** (n=976)

| Model | R2 | MAE (C) | RMSE (C) |
|---|---|---|---|
| Persistence | 0.943 [0.923, 0.946] | 1.778 [1.663, 1.881] | 2.453 [2.294, 2.606] |
| LinearRegression | 0.949 [0.930, 0.952] | 1.754 [1.624, 1.860] | 2.314 [2.151, 2.469] |
| RandomForest | 0.941 [0.918, 0.945] | 1.838 [1.729, 1.956] | 2.479 [2.336, 2.641] |

**Europe** (n=488)

| Model | R2 | MAE (C) | RMSE (C) |
|---|---|---|---|
| Persistence | 0.907 [0.828, 0.918] | 1.805 [1.559, 2.021] | 2.418 [2.093, 2.685] |
| LinearRegression | 0.912 [0.842, 0.921] | 1.836 [1.562, 2.067] | 2.347 [2.021, 2.624] |
| RandomForest | 0.899 [0.806, 0.910] | 1.949 [1.721, 2.169] | 2.519 [2.247, 2.787] |

**Asia** (n=488)

| Model | R2 | MAE (C) | RMSE (C) |
|---|---|---|---|
| Persistence | 0.939 [0.908, 0.945] | 1.752 [1.586, 1.932] | 2.487 [2.271, 2.704] |
| LinearRegression | 0.949 [0.922, 0.955] | 1.672 [1.474, 1.857] | 2.281 [2.049, 2.505] |
| RandomForest | 0.941 [0.910, 0.949] | 1.727 [1.559, 1.906] | 2.438 [2.198, 2.675] |

**Cross-validation (mean of May-Aug folds)**

                     R2    MAE   RMSE
model                                
LinearRegression  0.860  2.020  2.662
Persistence       0.837  2.137  2.867
RandomForest      0.845  2.141  2.810

**Paired tests on daily absolute error (p-values)**

         model_1          model_2  mean_abs_err_diff_C  p_ttest  p_wilcoxon
     Persistence LinearRegression               0.0245   0.4781      0.5508
     Persistence     RandomForest              -0.0598   0.0995      0.0773
LinearRegression     RandomForest              -0.0843   0.0107      0.0110

**Residual analysis (test period)**

           model  mean_resid  sd_resid   skew  excess_kurtosis  lag1_autocorr  durbin_watson
     Persistence      -0.184     2.446 -0.537            1.594         -0.119          2.237
LinearRegression      -0.008     2.314 -0.554            1.055          0.065          1.869
    RandomForest      -0.291     2.462 -0.488            1.191          0.039          1.923


### Notes for the report
- Data: Open-Meteo hourly 2025 temperature for 8 grid points (4 Europe, 4 Asia), converted to daily values. No values were filled in.
- Split: train Jan-Aug 2025, test Sep-Dec 2025 (chronological). Test months were never used for fitting.
- Hot day = daily max >= 30 C (absolute threshold). The percentile-based heatwave definition needs a 1991-2020 baseline, which this dataset does not have.
- Persistence ("tomorrow = today") is the baseline every model must beat.
- 95% CIs use a moving-block bootstrap (14-day blocks). Daily data are autocorrelated, so p-values from paired tests are approximate.
- Europe has few hot days in the test period, so Europe classification scores have wide intervals.
- This is a pilot study on one year of data, not a long-term climate analysis.
