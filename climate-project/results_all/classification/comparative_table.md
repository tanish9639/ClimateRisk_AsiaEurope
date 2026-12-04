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
